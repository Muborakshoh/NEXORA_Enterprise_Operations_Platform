import { Plus, Trash2 } from 'lucide-react';
import { CONTROL, Notes, type CustomFieldProps } from '../../shared/components/records';
import { Button } from '../../shared/components/ui';
import { formatMoney } from '../../shared/format';

interface Line {
  description: string;
  quantity: string | number;
  unit_price: string | number;
}

export const EMPTY_LINE: Line = { description: '', quantity: 1, unit_price: '' };

/** Lines of an invoice. The sums are only a preview: the server calculates the invoice. */
export function InvoiceItems({ value, onChange, values, errors }: CustomFieldProps) {
  const lines = Array.isArray(value) ? (value as Line[]) : [];
  const change = (index: number, part: Partial<Line>) => onChange(lines.map((line, i) => (i === index ? { ...line, ...part } : line)));
  const currency = String(values.currency || 'USD');
  const subtotal = lines.reduce((sum, line) => sum + (Number(line.quantity) || 0) * (Number(line.unit_price) || 0), 0);

  return (
    <fieldset>
      <legend className="block text-sm font-medium text-text-primary mb-1">Items *</legend>
      <div className="space-y-2">
        {lines.map((line, index) => (
          <div key={index} className="flex gap-2">
            <input aria-label={`Description ${index + 1}`} placeholder="Description" value={line.description} onChange={(e) => change(index, { description: e.target.value })} className={CONTROL} />
            <input aria-label={`Quantity ${index + 1}`} type="number" step="0.01" min="0" placeholder="Qty" value={line.quantity} onChange={(e) => change(index, { quantity: e.target.value })} className={CONTROL.replace('w-full', 'w-24')} />
            <input aria-label={`Unit price ${index + 1}`} type="number" step="0.01" min="0" placeholder="Price" value={line.unit_price} onChange={(e) => change(index, { unit_price: e.target.value })} className={CONTROL.replace('w-full', 'w-32')} />
            <button type="button" aria-label={`Remove item ${index + 1}`} onClick={() => onChange(lines.filter((_, i) => i !== index))} className="p-2 text-red-500 hover:bg-surface-2 rounded-lg">
              <Trash2 className="w-4 h-4" />
            </button>
          </div>
        ))}
      </div>
      <div className="mt-2 flex items-center justify-between">
        <Button type="button" size="sm" variant="secondary" icon={<Plus className="w-4 h-4" />} onClick={() => onChange([...lines, EMPTY_LINE])}>Add item</Button>
        <span className="text-sm text-text-muted">About {formatMoney(subtotal, currency)} before discount and tax</span>
      </div>
      <Notes errors={errors} />
    </fieldset>
  );
}
