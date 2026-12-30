/** How values of the API are shown. */

/** Money comes as an exact string; a currency is always shown with it. */
export function formatMoney(amount: string | number | null | undefined, currency: string): string {
  if (amount === null || amount === undefined) return '—';
  try {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency, currencyDisplay: 'code' }).format(Number(amount));
  } catch {
    return `${currency} ${amount}`;
  }
}

export function formatNumber(value: string | number | null | undefined): string {
  if (value === null || value === undefined) return '—';
  return new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(Number(value));
}

/** A calendar date (due date, issue date): the same day in every time zone. */
export function formatDate(value: string | null | undefined): string {
  if (!value) return '—';
  return new Date(`${value.slice(0, 10)}T00:00:00Z`).toLocaleDateString(undefined, { timeZone: 'UTC' });
}

/** A moment, in the time zone of the user. */
export function formatDateTime(value: string | null | undefined): string {
  return value ? new Date(value).toLocaleString() : '—';
}

/** partially_paid → Partially paid */
export function humanize(value: string | null | undefined): string {
  if (!value) return '—';
  const text = value.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
}

export function saveFile(blob: Blob, name: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

const EXTENSIONS: Record<string, string> = { excel: 'xlsx' };

/** Without characters that file systems reject. */
export function fileName(name: string, format: string): string {
  return `${name.replace(/[\\/:*?"<>|]+/g, ' ').trim() || 'file'}.${EXTENSIONS[format] ?? format}`;
}
