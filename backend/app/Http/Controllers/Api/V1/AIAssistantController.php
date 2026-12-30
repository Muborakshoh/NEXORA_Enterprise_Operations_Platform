<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Models\AIAssistant;
use App\Models\AIConversation;
use App\Services\Ai\AiProvider;
use App\Services\Ai\ChatService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'config.max_tokens' => 'nullable|integer|between:1,65536',
            'config.system_prompt' => 'nullable|string|max:20000',
            'config.context_window' => 'nullable|integer|between:1,50',
            'config.tools_enabled' => 'nullable|boolean',
            'config.allowed_tools' => 'nullable|array',
            'api_key' => 'nullable|string|max:500',
            'provider' => ['nullable', Rule::in(AiProvider::PROVIDERS)],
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
            'model' => 'sometimes|required|string|max:255',
            'capabilities' => 'nullable|array',
            'capabilities.*' => 'in:chat,analysis,prediction,anomaly_detection,recommendation,data_query,report_generation',
            'config' => 'nullable|array',
            'config.temperature' => 'nullable|numeric|between:0,2',
            'config.max_tokens' => 'nullable|integer|between:1,65536',
            'config.system_prompt' => 'nullable|string|max:20000',
            'config.context_window' => 'nullable|integer|between:1,50',
            'config.tools_enabled' => 'nullable|boolean',
            'config.allowed_tools' => 'nullable|array',
            'api_key' => 'nullable|string|max:500',
            'provider' => ['nullable', Rule::in(AiProvider::PROVIDERS)],
            'is_active' => 'sometimes|boolean',
        ]);

        // The stored key belongs to the old provider and must not be sent to another one.
        if (isset($validated['provider']) && $validated['provider'] !== $item->provider && $item->has_api_key && empty($validated['api_key'])) {
            throw ValidationException::withMessages(['api_key' => ['Enter a key of the new provider.']]);
        }

        $item->update($validated);
        return $this->ok($item);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $item = $this->orgModel($request, AIAssistant::class, $id);
        $item->delete();
        return $this->ok(null);
    }

    public function sendMessage(Request $request, ChatService $chat, string $id): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:20000',
            'conversation_id' => 'nullable|uuid',
        ]);

        $assistant = $this->orgModel($request, AIAssistant::class, $id);
        $message = $chat->send($request->user(), $assistant, $validated['message'], $validated['conversation_id'] ?? null);

        return $this->ok(['message' => $message, 'conversation_id' => $message->conversation_id]);
    }

    /** Checks a key with the provider. The key is neither stored nor logged. */
    public function models(Request $request, AiProvider $provider): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(AiProvider::PROVIDERS)],
            'api_key' => 'required|string|max:500',
        ]);

        return $this->ok(['models' => $provider->models($validated['provider'], $validated['api_key'])]);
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
}
