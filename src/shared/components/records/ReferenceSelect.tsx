import { useEffect, useState } from 'react';
import { getErrorMessage } from '../../../core/api/client';
import { resourceApi } from '../../../core/api/resources';
import type { Option, Reference } from './fields';
import { CONTROL } from './control';

const PAGE = 200;

interface ReferenceSelectProps {
  id: string;
  reference: Reference;
  value: string;
  /** Name of the present choice, in case it is not among the loaded ones. */
  currentLabel?: string;
  onChange: (value: string) => void;
}

/** A choice among the records of another list. Long lists can be searched. */
export function ReferenceSelect({ id, reference, value, currentLabel, onChange }: ReferenceSelectProps) {
  const [choices, setChoices] = useState<Option[]>([]);
  const [chosen, setChosen] = useState<Option | null>(value && currentLabel ? { value, label: currentLabel } : null);
  const [isLong, setIsLong] = useState(false);
  const [search, setSearch] = useState('');
  const [state, setState] = useState<string>('Loading…');
  const { path, key } = reference;
  const params = JSON.stringify(reference.params ?? {});

  useEffect(() => {
    let isCurrent = true;
    const timer = setTimeout(async () => {
      try {
        const { items, total } = await resourceApi<{ id: string }>(path, key).list({ ...JSON.parse(params), search, limit: PAGE });
        if (!isCurrent) return;
        setChoices(items.map((row) => ({ value: row.id, label: reference.label(row as never) })));
        if (total > PAGE) setIsLong(true);
        setState('');
      } catch (err) {
        if (isCurrent) setState(getErrorMessage(err));
      }
    }, search ? 300 : 0);
    return () => { isCurrent = false; clearTimeout(timer); };
    // The label function is new on every render, but always the same.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [path, key, params, search]);

  const all = chosen && value === chosen.value && !choices.some((o) => o.value === value) ? [chosen, ...choices] : choices;

  return (
    <div className="space-y-2">
      {isLong && (
        <input
          type="search"
          aria-label="Search the choices"
          placeholder="Search…"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          className={CONTROL}
        />
      )}
      <select
        id={id}
        value={value}
        onChange={(e) => {
          setChosen(all.find((o) => o.value === e.target.value) ?? null);
          onChange(e.target.value);
        }}
        className={CONTROL}
      >
        <option value="">{state || (all.length === 0 ? 'Nothing to choose yet' : '—')}</option>
        {all.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
    </div>
  );
}
