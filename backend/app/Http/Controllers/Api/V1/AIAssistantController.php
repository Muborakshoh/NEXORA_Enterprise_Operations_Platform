<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIAssistant;
use App\Models\AIConversation;
use App\Models\AIMessage;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AIAssistantController extends Controller
{
    use ParsesFilters;

    public function index(Request $request): JsonResponse
    {
        $query = AIAssistant::where('organization_id', $request->user()->organization_id);
        $this->applySearch($query, $request, ['name', 'description', 'model']);
        $this->applyValues($query, $request, ['model']);
        $this->applyFlag($query, $request, 'is_active');

        return $this->page($request, $query->orderByDesc('created_at'), 'assistants');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAssistant::class, $id);
        return $this->ok($item);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'model' => 'required|string|max:255',
            'capabilities' => 'nullable|array',
            'capabilities.*' => 'in:chat,analysis,prediction,anomaly_detection,recommendation,data_query,report_generation',
            'config' => 'nullable|array',
            'config.temperature' => 'nullable|numeric|between:0,2',
            'config.max_tokens' => 'nullable|integer|min:1',
            'config.system_prompt' => 'nullable|string',
            'config.context_window' => 'nullable|integer|min:1',
            'config.tools_enabled' => 'nullable|boolean',
            'config.allowed_tools' => 'nullable|array',
            'api_key' => 'nullable|string',
            'provider' => 'nullable|string|in:groq,gemini,custom',
            'is_active' => 'sometimes|boolean',
        ]);

        $validated['organization_id'] = Auth::user()->organization_id;
        $validated['created_by'] = Auth::id();

        $item = AIAssistant::create($validated);
        return $this->ok($item->refresh(), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAssistant::class, $id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'capabilities' => 'nullable|array',
            'capabilities.*' => 'in:chat,analysis,prediction,anomaly_detection,recommendation,data_query,report_generation',
            'config' => 'nullable|array',
            'config.temperature' => 'nullable|numeric|between:0,2',
            'config.max_tokens' => 'nullable|integer|min:1',
            'config.system_prompt' => 'nullable|string',
            'config.context_window' => 'nullable|integer|min:1',
            'config.tools_enabled' => 'nullable|boolean',
            'config.allowed_tools' => 'nullable|array',
            'api_key' => 'nullable|string',
            'provider' => 'nullable|string|in:groq,gemini,custom',
            'is_active' => 'sometimes|boolean',
        ]);

        $item->update($validated);
        return $this->ok($item);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAssistant::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function sendMessage(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string',
            'conversation_id' => 'nullable|uuid',
        ]);

        $assistant = $this->orgModel($request, AIAssistant::class, $id);

        $conversation = null;
        if (!empty($validated['conversation_id'])) {
            // Private to its user, and bound to one assistant.
            $conversation = AIConversation::where('user_id', Auth::id())
                ->where('assistant_id', $assistant->id)
                ->findOrFail($validated['conversation_id']);
        }

        if (!$conversation) {
            $conversation = AIConversation::create([
                'assistant_id' => $assistant->id,
                'user_id' => Auth::id(),
                'title' => Str::limit($validated['message'], 50, ''),
            ]);
        }

        // Save user message
        AIMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $validated['message'],
            'created_at' => now(),
        ]);

        // Call external API if api_key is set
        $assistantResponse = null;
        if (!empty($assistant->api_key)) {
            try {
                $assistantResponse = $this->callExternalApi($assistant, $conversation, $validated['message']);
            } catch (\Exception $e) {
                Log::warning('AI API failed: ' . $e->getMessage());
                $assistantResponse = 'The AI provider did not return an answer. An administrator can check the assistant settings.';
            }
        }

        // Fallback if no API key or API failed
        if (!$assistantResponse) {
            $assistantResponse = 'This is a response from ' . $assistant->name . '. (No API key configured — add one in assistant settings to enable real AI responses.)';
        }

        $responseMessage = AIMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $assistantResponse,
            'created_at' => now(),
        ]);

        return $this->ok([
            'message' => $responseMessage,
            'conversation_id' => $conversation->id,
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $request->validate(['assistant_id' => 'nullable|uuid']);

        $query = AIConversation::where('user_id', $request->user()->id)->with('assistant');
        $this->applyValues($query, $request, ['assistant_id']);

        return $this->page($request, $query->orderByDesc('updated_at'), 'conversations');
    }

    public function showConversation(Request $request, string $id): JsonResponse
    {
        $conversation = AIConversation::with(['messages' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])->where('user_id', Auth::id())->findOrFail($id);
        return $this->ok($conversation);
    }

    // ─── External API Methods ───────────────────────────────────────────────────

    private function callExternalApi(AIAssistant $assistant, AIConversation $conversation, string $message): ?string
    {
        $apiKey = $assistant->api_key;
        if (empty($apiKey)) {
            return null;
        }

        $provider = $assistant->provider ?? 'gemini';
        $temperature = $assistant->config['temperature'] ?? 0.7;
        $maxTokens = $assistant->config['max_tokens'] ?? 2048;

        // Build conversation history
        $history = AIMessage::where('conversation_id', $conversation->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        if ($provider === 'groq') {
            return $this->callGroqApi($apiKey, $assistant->model, $history, $message, $temperature, $maxTokens);
        }

        // Default: Gemini
        return $this->callGeminiApi($apiKey, $assistant->model, $history, $message, $temperature, $maxTokens);
    }

    private function callGroqApi(string $apiKey, string $model, $history, string $message, float $temperature, int $maxTokens): string
    {
        $messages = [];
        foreach ($history as $msg) {
            $messages[] = [
                'role' => $msg->role === 'assistant' ? 'assistant' : 'user',
                'content' => $msg->content,
            ];
        }

        // Add current message if not the last one
        $lastMsg = $history->last();
        if (!$lastMsg || $lastMsg->content !== $message) {
            $messages[] = ['role' => 'user', 'content' => $message];
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];

        $data = $this->callProvider(
            'https://api.groq.com/openai/v1/chat/completions',
            ['Authorization' => 'Bearer ' . $apiKey],
            $payload,
        );

        return $data['choices'][0]['message']['content'] ?? throw new \RuntimeException('empty answer');
    }

    private function callGeminiApi(string $apiKey, string $model, $history, string $message, float $temperature, int $maxTokens): string
    {
        $contents = [];
        foreach ($history as $msg) {
            $contents[] = [
                'role' => $msg->role === 'user' ? 'user' : 'model',
                'parts' => [['text' => $msg->content]],
            ];
        }

        $lastMsg = $history->last();
        if (!$lastMsg || $lastMsg->content !== $message || $lastMsg->role !== 'user') {
            $contents[] = ['role' => 'user', 'parts' => [['text' => $message]]];
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        // The key goes in a header: URLs end up in logs and error messages.
        $data = $this->callProvider($url, ['x-goog-api-key' => $apiKey], $payload);

        return $data['candidates'][0]['content']['parts'][0]['text'] ?? throw new \RuntimeException('empty answer');
    }

    private function callProvider(string $url, array $headers, array $payload): array
    {
        $response = Http::withHeaders($headers)->timeout(30)->post($url, $payload);

        // The body is left out: providers quote the rejected key in it.
        if (! $response->successful()) {
            throw new \RuntimeException('HTTP ' . $response->status());
        }

        return $response->json() ?? [];
    }
}
