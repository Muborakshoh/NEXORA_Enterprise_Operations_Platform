import { useId, useRef, useState, type FormEvent } from 'react';
import { ApiClientError, getErrorMessage, requestId } from '../../../core/api/client';
import { Button, ErrorAlert, Input, Modal } from '../ui';
import { emptyValue, initialValues, payload, read, type Field, type Values } from './fields';
import { CONTROL } from './control';
import { ReferenceSelect } from './ReferenceSelect';

interface RecordFormProps {
  title: string;
  fields: Field[];
  /** The record to change; null creates a new one. */
  record?: object | null;
  submitLabel: string;
  size?: 'sm' | 'md' | 'lg' | 'xl';
  /** A rejection is shown in the form. `attempt` stays the same while the form is open; `values` is the whole form, `data` only what the API needs. */
  onSubmit: (data: Values, attempt: string, values: Values) => Promise<unknown>;
  onClose: () => void;
}

/** A form in a dialog. Mount it to open it. */
export function RecordForm({ title, fields, record = null, submitLabel, size = 'lg', onSubmit, onClose }: RecordFormProps) {
  const [values, setValues] = useState(() => initialValues(fields, record));
  const [details, setDetails] = useState<Record<string, string[]>>({});
  const [error, setError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const attempt = useRef(requestId());
  const formId = useId();

  const change = (changes: Values) => setValues((prev) => ({ ...prev, ...changes }));
  const visible = fields.filter((field) => !(record && field.createOnly) && (field.visible?.(values) ?? true));

  const messages = (name: string) =>
    Object.entries(details).filter(([key]) => key === name || key.startsWith(`${name}.`)).flatMap(([, list]) => list);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (isSaving) return;
    setDetails({});
    setError(null);

    const data = payload(fields, values, record);
    if (record && Object.keys(data).length === 0) {
      onClose();
      return;
    }

    setIsSaving(true);
    try {
      await onSubmit(data, attempt.current, values);
      onClose();
    } catch (err) {
      const found = err instanceof ApiClientError ? err.details ?? {} : {};
      setDetails(found);
      const shown = (key: string) => visible.some(({ name }) => key === name || key.startsWith(`${name}.`));
      const rest = Object.entries(found).filter(([key]) => !shown(key)).flatMap(([, list]) => list);
      if (rest.length > 0) setError(rest.slice(0, 3).join(' '));
      else if (Object.keys(found).length === 0) setError(getErrorMessage(err));
      setIsSaving(false);
    }
  };

  return (
    <Modal isOpen onClose={onClose} title={title} size={size}>
      <form onSubmit={submit} className="space-y-4" noValidate>
        {visible.map((field) => {
          const id = `${formId}-${field.name}`;
          const errors = messages(field.name);
          const value = values[field.name];
          const label = field.required ? `${field.label} *` : field.label;
          const set = (next: unknown) => change({
            ...Object.fromEntries(fields.filter(({ name }) => field.resets?.includes(name)).map((f) => [f.name, f.initial ?? emptyValue(f)])),
            [field.name]: next,
          });
          const choices = typeof field.options === 'function' ? field.options(values) : field.options ?? [];

          let control;
          switch (field.type) {
            case 'checkbox':
              return (
                <div key={field.name}>
                  <div className="flex items-center gap-2">
                    <input id={id} type="checkbox" checked={Boolean(value)} onChange={(e) => set(e.target.checked)} />
                    <label htmlFor={id} className="text-sm text-text-primary">{field.label}</label>
                  </div>
                  <Notes help={field.help} errors={errors} />
                </div>
              );
            case 'multiselect': {
              const chosen = value as string[];
              return (
                <fieldset key={field.name}>
                  <legend className="block text-sm font-medium text-text-primary mb-1">{label}</legend>
                  <div className="flex flex-wrap gap-x-4 gap-y-1">
                    {choices.length === 0 && <span className="text-sm text-text-muted">Nothing to choose</span>}
                    {choices.map((o) => (
                      <label key={o.value} className="flex items-center gap-2 text-sm text-text-primary">
                        <input
                          type="checkbox"
                          checked={chosen.includes(o.value)}
                          onChange={(e) => set(e.target.checked ? [...chosen, o.value] : chosen.filter((v) => v !== o.value))}
                        />
                        {o.label}
                      </label>
                    ))}
                  </div>
                  <Notes help={field.help} errors={errors} />
                </fieldset>
              );
            }
            case 'custom':
              return (
                <div key={field.name}>
                  {field.render?.({ id, value, onChange: set, values, setValues: change, errors, isNew: !record })}
                </div>
              );
            case 'textarea':
              control = <textarea id={id} rows={3} value={String(value)} placeholder={field.placeholder} onChange={(e) => set(e.target.value)} className={CONTROL} />;
              break;
            case 'select':
              control = (
                <select id={id} value={String(value)} onChange={(e) => set(e.target.value)} className={CONTROL}>
                  {(!field.required || value === '') && <option value="">{field.required ? 'Choose…' : '—'}</option>}
                  {choices.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </select>
              );
              break;
            case 'reference':
              control = (
                <ReferenceSelect
                  id={id}
                  reference={field.reference!}
                  value={String(value)}
                  currentLabel={field.reference!.current && (read(record, field.reference!.current) as string | undefined)}
                  onChange={set}
                />
              );
              break;
            default:
              return (
                <div key={field.name}>
                  <Input
                    id={id}
                    label={label}
                    type={field.type ?? 'text'}
                    step={field.type === 'number' ? field.step ?? 'any' : undefined}
                    autoComplete={field.type === 'password' ? 'new-password' : 'off'}
                    placeholder={field.placeholder}
                    value={String(value || (value === 0 ? 0 : field.type === 'color' ? '#3b82f6' : ''))}
                    onChange={(e) => set(e.target.value)}
                    error={errors.join(' ') || undefined}
                  />
                  <Notes help={field.help} errors={[]} />
                </div>
              );
          }

          return (
            <div key={field.name}>
              <label htmlFor={id} className="block text-sm font-medium text-text-primary mb-1">{label}</label>
              {control}
              <Notes help={field.help} errors={errors} />
            </div>
          );
        })}

        <ErrorAlert message={error} />
        <div className="flex gap-3 pt-4">
          <Button type="submit" className="flex-1" disabled={isSaving}>{isSaving ? 'Saving…' : submitLabel}</Button>
          <Button type="button" variant="secondary" className="flex-1" onClick={onClose}>Cancel</Button>
        </div>
      </form>
    </Modal>
  );
}

export function Notes({ help, errors }: { help?: string; errors: string[] }) {
  return (
    <>
      {help && <p className="mt-1 text-xs text-text-muted">{help}</p>}
      {errors.length > 0 && <p className="mt-1 text-sm text-red-500">{errors.join(' ')}</p>}
    </>
  );
}
