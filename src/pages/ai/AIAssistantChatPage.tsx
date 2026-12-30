/**
 * AI Assistant Chat Page
 * 
 * Chat interface for AI assistants.
 */

import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Send, Bot, User } from 'lucide-react';
import { useAI } from '../../app/providers/AIProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { Button, ErrorAlert } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { AIMessage } from '../../core/types/ai';

export function AIAssistantChatPage() {
  const { assistants, sendMessage } = useAI();
  const { can } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();
  const selectedAssistantId = searchParams.get('assistant') ?? '';
  const action = useAction();
  const [conversationId, setConversationId] = useState<string | undefined>();
  const [messages, setMessages] = useState<AIMessage[]>([]);
  const [inputMessage, setInputMessage] = useState('');

  useListFilters(assistants.load, { is_active: true });

  const handleSendMessage = async () => {
    if (!inputMessage.trim() || !selectedAssistantId || action.isRunning) return;

    const userMessage: AIMessage = {
      id: Date.now().toString(),
      role: 'user',
      content: inputMessage,
      tool_calls: null,
      tool_results: null,
      metadata: null,
      created_at: new Date().toISOString(),
    };

    setMessages(prev => [...prev, userMessage]);
    setInputMessage('');

    await action.run(async () => {
      const response = await sendMessage(selectedAssistantId, inputMessage, conversationId);
      setMessages(prev => [...prev, response.message]);
      setConversationId(response.conversation_id);
    });
  };

  const handleKeyPress = (e: React.KeyboardEvent) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      handleSendMessage();
    }
  };

  const selectedAssistant = assistants.items.find(a => a.id === selectedAssistantId);

  return (
    <div className="flex flex-col h-[calc(100vh-12rem)]">
      <div className="flex items-center justify-between mb-6">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">AI Assistant</h1>
          <p className="text-text-muted mt-1">Chat with AI assistants</p>
        </div>
        <div>
          <select
            aria-label="Assistant"
            value={selectedAssistantId}
            onChange={(e) => {
              setSearchParams(e.target.value ? { assistant: e.target.value } : {});
              action.clear();
              setMessages([]);
              setConversationId(undefined);
            }}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">Select assistant</option>
            {assistants.items.map(assistant => (
              <option key={assistant.id} value={assistant.id}>
                {assistant.name} ({assistant.model})
              </option>
            ))}
          </select>
        </div>
      </div>

      <ErrorAlert message={assistants.error} onRetry={assistants.reload} />

      {!selectedAssistantId ? (
        <div className="flex-1 flex items-center justify-center bg-surface-1 border border-border-subtle rounded-lg">
          <div className="text-center">
            <Bot className="w-16 h-16 text-text-muted mx-auto mb-4" />
            {assistants.total > 0 || assistants.isLoading || assistants.error ? (
              <p className="text-text-muted">Select an assistant to start chatting</p>
            ) : (
              <p className="text-text-muted">
                AI is not available yet: no active assistant.{' '}
                {can('ai.manage')
                  ? <Link to="/ai/assistants" className="text-accent-500 hover:underline">Set one up with a provider key</Link>
                  : 'Ask an administrator of your organization to set one up.'}
              </p>
            )}
          </div>
        </div>
      ) : (
        <>
          {/* Messages */}
          <div className="flex-1 overflow-y-auto bg-surface-1 border border-border-subtle rounded-lg p-4 mb-4">
            {messages.length === 0 ? (
              <div className="flex items-center justify-center h-full">
                <div className="text-center">
                  <Bot className="w-12 h-12 text-text-muted mx-auto mb-4" />
                  <p className="text-text-muted">Start a conversation with {selectedAssistant?.name}</p>
                </div>
              </div>
            ) : (
              <div className="space-y-4">
                {messages.map((message) => (
                  <div
                    key={message.id}
                    className={`flex gap-3 ${message.role === 'user' ? 'justify-end' : 'justify-start'}`}
                  >
                    {message.role !== 'user' && (
                      <div className="w-8 h-8 bg-purple-500/10 rounded-lg flex items-center justify-center flex-shrink-0">
                        <Bot className="w-4 h-4 text-purple-500" />
                      </div>
                    )}
                    <div
                      className={`max-w-[70%] rounded-lg p-3 ${
                        message.role === 'user'
                          ? 'bg-accent-500 text-white'
                          : 'bg-surface-2 text-text-primary'
                      }`}
                    >
                      <p className="text-sm whitespace-pre-wrap">{message.content}</p>
                      <p className={`text-xs mt-1 ${message.role === 'user' ? 'text-white/70' : 'text-text-muted'}`}>
                        {new Date(message.created_at).toLocaleTimeString()}
                      </p>
                    </div>
                    {message.role === 'user' && (
                      <div className="w-8 h-8 bg-accent-500 rounded-lg flex items-center justify-center flex-shrink-0">
                        <User className="w-4 h-4 text-white" />
                      </div>
                    )}
                  </div>
                ))}
                {action.isRunning && (
                  <div className="flex gap-3">
                    <div className="w-8 h-8 bg-purple-500/10 rounded-lg flex items-center justify-center flex-shrink-0">
                      <Bot className="w-4 h-4 text-purple-500" />
                    </div>
                    <div className="bg-surface-2 rounded-lg p-3">
                      <div className="flex gap-1">
                        <div className="w-2 h-2 bg-text-muted rounded-full animate-bounce" style={{ animationDelay: '0ms' }} />
                        <div className="w-2 h-2 bg-text-muted rounded-full animate-bounce" style={{ animationDelay: '150ms' }} />
                        <div className="w-2 h-2 bg-text-muted rounded-full animate-bounce" style={{ animationDelay: '300ms' }} />
                      </div>
                    </div>
                  </div>
                )}
              </div>
            )}
          </div>

          <ErrorAlert message={action.error} onDismiss={action.clear} />

          {/* Input */}
          <div className="flex gap-2">
            <textarea
              value={inputMessage}
              onChange={(e) => setInputMessage(e.target.value)}
              onKeyPress={handleKeyPress}
              placeholder="Type your message..."
              rows={1}
              className="flex-1 px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary placeholder:text-text-muted focus:outline-none focus:border-accent-500 resize-none"
            />
            <Button
              onClick={handleSendMessage}
              disabled={!inputMessage.trim() || action.isRunning}
              icon={<Send className="w-4 h-4" />}
            >
              Send
            </Button>
          </div>
        </>
      )}
    </div>
  );
}
