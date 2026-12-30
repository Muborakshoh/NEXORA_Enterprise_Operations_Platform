/** Manages AI assistants and their provider keys. */

import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAI } from '../../app/providers/AIProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { assistantsApi } from '../../core/api/ai';
import type { AIAssistant, AIProviderId, CreateAssistantRequest, ProviderModel } from '../../core/types/ai';
import { AssistantCard } from '../../shared/components/ai';
import { CONTROL, Notes, RecordForm, type CustomFieldProps, type Field } from '../../shared/components/records';
import { Button, ErrorAlert, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

const KEY_PAGES: Record<AIProviderId, string> = {
  groq: 'https://console.groq.com/keys',
  gemini: 'https://aistudio.google.com/app/apikey',
};

const fields = (assistant: AIAssistant | null): Field[] => [
  { name: 'name', label: 'Name', required: true },
  { name: 'description', label: 'Description', type: 'textarea' },
  {
    name: 'provider', label: 'Provider', type: 'select', required: true, initial: 'groq', resets: ['api_key', 'model'],
    options: [{ value: 'groq', label: 'Groq' }, { value: 'gemini', label: 'Google Gemini' }],
  },
  {
    name: 'api_key', label: 'API key', type: 'password', required: !assistant,
    help: assistant?.has_api_key ? 'Leave empty to keep the present key.' : 'Stored encrypted on the server and never shown again.',
  },
  { name: 'model', label: 'Model', type: 'custom', required: true, render: (props) => <ModelPicker {...props} /> },
  { name: 'config.system_prompt', label: 'Instructions', type: 'textarea', help: 'What the assistant should know and how it should answer.' },
  { name: 'config.temperature', label: 'Temperature', type: 'number', step: '0.1', initial: 0.7, help: '0 to 2: higher answers vary more.' },
  { name: 'config.max_tokens', label: 'Longest answer, tokens', type: 'number', step: '1', initial: 2048 },
];

/** The models that the key can use, as the provider itself lists them. The server asks, not the browser. */
function ModelPicker({ id, value, onChange, values, errors }: CustomFieldProps) {
  const [loaded, setLoaded] = useState<{ key: string; models: ProviderModel[] } | null>(null);
  const action = useAction();
  const provider = values.provider as AIProviderId;
  const apiKey = String(values.api_key ?? '').trim();
  const key = `${provider} ${apiKey}`;
  const models = loaded?.key === key ? loaded.models : null;
  const present = String(value ?? '');

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap items-center gap-3">
        <Button type="button" size="sm" variant="secondary" disabled={!apiKey || action.isRunning} onClick={() => void action.run(async () => {
          const answer = await assistantsApi.models(provider, apiKey);
          setLoaded({ key, models: answer.models });
          if (!answer.models.some((model) => model.id === present)) onChange('');
        })}>
          {action.isRunning ? 'Checking…' : 'Check key and list models'}
        </Button>
        {KEY_PAGES[provider] && (
          <a href={KEY_PAGES[provider]} target="_blank" rel="noopener noreferrer" className="text-sm text-accent-500 hover:underline">Get a key</a>
        )}
      </div>
      <ErrorAlert message={action.error} />
      <label htmlFor={id} className="block text-sm font-medium text-text-primary">Model *</label>
      <select id={id} value={present} onChange={(e) => onChange(e.target.value)} disabled={!models && !present} className={CONTROL}>
        <option value="">{models ? 'Choose…' : 'Check the key first'}</option>
        {present && !models?.some((model) => model.id === present) && <option value={present}>{present}</option>}
        {models?.map((model) => <option key={model.id} value={model.id}>{model.name}</option>)}
      </select>
      <Notes errors={errors} />
    </div>
  );
}

export function AIAssistantsPage() {
  const navigate = useNavigate();
  const { assistants, createAssistant, deleteAssistant, updateAssistant } = useAI();
  const { can } = useAuth();
  const canManage = can('ai.manage');
  const action = useAction();
  const [search, setSearch] = useState('');
  const [edited, setEdited] = useState<AIAssistant | 'new' | null>(null);
  const record = edited === 'new' ? null : edited;

  useListFilters(assistants.load, { search });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={assistants}
        title="AI Assistants"
        description="Assistants answer through your own account at Groq or Google Gemini; messages are sent there"
        noun="assistants"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Assistant', onClick: () => setEdited('new') } : undefined}
      >
        {(assistant) => (
          <AssistantCard
            key={assistant.id}
            assistant={assistant}
            onChat={can('ai.use') && assistant.is_active ? () => navigate(`/ai/assistant?assistant=${assistant.id}`) : undefined}
            {...(canManage && {
              onEdit: () => setEdited(assistant),
              onToggle: () => void action.run(async () => { await updateAssistant(assistant.id, { is_active: !assistant.is_active }); }),
              onDelete: () => {
                if (confirm('Delete this assistant?')) void action.run(() => deleteAssistant(assistant.id));
              },
            })}
          />
        )}
      </SearchableList>

      {edited && (
        <RecordForm
          title={record ? 'Edit Assistant' : 'Create Assistant'}
          submitLabel={record ? 'Save' : 'Create Assistant'}
          fields={fields(record)}
          record={record}
          onClose={() => setEdited(null)}
          onSubmit={(data) => (record ? updateAssistant(record.id, data) : createAssistant(data as unknown as CreateAssistantRequest))}
        />
      )}
    </div>
  );
}
