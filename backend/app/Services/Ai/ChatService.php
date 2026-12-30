<?php

namespace App\Services\Ai;

use App\Models\AIAssistant;
use App\Models\AIConversation;
use App\Models\AIMessage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatService
{
    private const MAX_HISTORY = 50;

    public function __construct(private readonly AiProvider $provider) {}

    /** The question is stored only together with its answer, so a failed one can simply be repeated. */
    public function send(User $user, AIAssistant $assistant, string $text, ?string $conversationId): AIMessage
    {
        // Private to its user, and bound to one assistant.
        $conversation = $conversationId === null ? null : AIConversation::where('user_id', $user->id)
            ->where('assistant_id', $assistant->id)
            ->findOrFail($conversationId);

        // The columns keep whole seconds, so quick questions would share a time and lose their order.
        $last = $conversation?->messages()->max('created_at');
        $askedAt = $last === null ? now() : max(now(), Carbon::parse($last)->addSecond());
        $answer = $this->provider->complete(
            $assistant,
            [...$this->history($assistant, $conversation), ['role' => 'user', 'content' => $text]],
            $assistant->config['system_prompt'] ?? null,
        );

        return DB::transaction(function () use ($user, $assistant, $text, $conversation, $askedAt, $answer) {
            $conversation ??= AIConversation::create([
                'assistant_id' => $assistant->id,
                'user_id' => $user->id,
                'title' => Str::limit($text, 50, ''),
            ]);
            $conversation->touch();

            AIMessage::create([
                'conversation_id' => $conversation->id, 'role' => 'user', 'content' => $text, 'created_at' => $askedAt,
            ]);

            return AIMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $answer,
                'created_at' => max(now(), $askedAt->copy()->addSecond()),
            ]);
        });
    }

    private function history(AIAssistant $assistant, ?AIConversation $conversation): array
    {
        if ($conversation === null) {
            return [];
        }

        $limit = min(max((int) ($assistant->config['context_window'] ?? 20), 1), self::MAX_HISTORY);

        return $conversation->messages()
            ->reorder()
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (AIMessage $m) => ['role' => $m->role === 'assistant' ? 'assistant' : 'user', 'content' => $m->content])
            ->values()
            ->all();
    }
}
