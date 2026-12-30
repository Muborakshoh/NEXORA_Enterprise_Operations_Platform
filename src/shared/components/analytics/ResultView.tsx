/** Result of an aggregation: a figure, a line or bars, and always the numbers themselves. */

import { useState, type KeyboardEvent, type PointerEvent } from 'react';
import type { AggregationDataPoint, AggregationResult } from '../../../core/types/analytics';
import { formatMoney, formatNumber, humanize } from '../../format';

export type ResultForm = 'auto' | 'table';

const MAX_CHARTS = 6;
const MAX_BARS = 12;
const LINE = 'var(--color-accent-500)';

interface ResultViewProps {
  result: Pick<AggregationResult, 'data' | 'metadata'>;
  form?: ResultForm;
  /** What is shown, for people who do not see the chart. */
  title: string;
}

export function ResultView({ result, form = 'auto', title }: ResultViewProps) {
  const { data, metadata } = result;
  if (data.length === 0) return <p className="text-text-muted">No records in this period</p>;

  const hasTime = data.some((point) => point.timestamp);
  const names = Object.keys(data[0].dimensions ?? {});
  const isFigure = !hasTime && names.every((name) => name === 'currency');

  // Different units never share an axis: every currency, and over time every group, has a chart of its own.
  const charts = new Map<string, AggregationDataPoint[]>();
  if (form !== 'table' && !isFigure) {
    for (const point of data) {
      const key = hasTime ? groupName(point, names) : String(point.value_exact === undefined ? '' : point.dimensions?.currency ?? '');
      charts.set(key, [...(charts.get(key) ?? []), point]);
    }
  }
  const shown = [...charts].slice(0, MAX_CHARTS);

  return (
    <div className="space-y-4">
      {isFigure && form !== 'table' ? (
        <div className="text-3xl font-semibold text-text-primary">
          {data.map((point, index) => <div key={index}>{formatValue(point)}</div>)}
        </div>
      ) : (
        <>
          {shown.map(([name, points]) => (
            <figure key={name} className="m-0">
              {name && <figcaption className="text-sm text-text-secondary mb-2">{name}</figcaption>}
              {hasTime ? <LineChart points={points} label={`${title} ${name}`} /> : <Bars points={points} names={names} />}
            </figure>
          ))}
          {charts.size > MAX_CHARTS && <p className="text-xs text-text-muted">{charts.size - MAX_CHARTS} more groups are in the table.</p>}
          {form === 'table' ? <ResultTable data={data} names={names} hasTime={hasTime} /> : (
            <details>
              <summary className="text-sm text-text-muted cursor-pointer">Show as a table</summary>
              <div className="mt-2"><ResultTable data={data} names={names} hasTime={hasTime} /></div>
            </details>
          )}
        </>
      )}
      <p className="text-xs text-text-muted">
        {formatNumber(metadata.total_records)} {metadata.total_records === 1 ? 'record' : 'records'}{metadata.truncated && '. Only the first 1,000 rows are shown'}
      </p>
    </div>
  );
}

function groupName(point: AggregationDataPoint, names: string[]): string {
  return names.map((name) => humanize(String(point.dimensions?.[name] ?? 'none'))).join(' · ');
}

function formatValue(point: AggregationDataPoint): string {
  const currency = point.dimensions?.currency;
  return point.value_exact !== undefined && currency ? formatMoney(point.value_exact, String(currency)) : formatNumber(point.value);
}

/** Periods are cut in UTC, so they are shown in UTC. */
function formatPeriod(timestamp: string): string {
  const date = new Date(timestamp);
  const isDay = date.getUTCHours() === 0 && date.getUTCMinutes() === 0;
  return isDay ? date.toLocaleDateString(undefined, { timeZone: 'UTC' }) : date.toLocaleString(undefined, { timeZone: 'UTC' });
}

const compact = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });

/** Round axis steps that cover the values and zero. */
function axis(values: number[]): number[] {
  const low = Math.min(0, ...values);
  const high = Math.max(0, ...values);
  const raw = (high - low || 1) / 3;
  const power = 10 ** Math.floor(Math.log10(raw));
  const step = [1, 2, 5, 10].map((n) => n * power).find((n) => n >= raw)!;
  const ticks = [];
  for (let n = Math.floor(low / step); n <= Math.ceil((high || (low ? 0 : 1)) / step); n++) ticks.push(n * step);
  return ticks;
}

function LineChart({ points, label }: { points: AggregationDataPoint[]; label: string }) {
  const [active, setActive] = useState<number | null>(null);
  const times = points.map((point) => new Date(point.timestamp!).getTime());
  const first = times[0];
  const span = times[times.length - 1] - first;
  const ticks = axis(points.map((point) => point.value));
  const [low, high] = [ticks[0], ticks[ticks.length - 1]];
  const x = (index: number) => (span === 0 ? 50 : ((times[index] - first) / span) * 100);
  const y = (value: number) => 100 - ((value - low) / (high - low)) * 100;

  const follow = (event: PointerEvent<HTMLDivElement>) => {
    const box = event.currentTarget.getBoundingClientRect();
    const position = ((event.clientX - box.left) / box.width) * 100;
    setActive(points.reduce((best, _, i) => (Math.abs(x(i) - position) < Math.abs(x(best) - position) ? i : best), 0));
  };
  const step = (event: KeyboardEvent) => {
    const change = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
    if (!change) return;
    event.preventDefault();
    setActive((index) => Math.min(Math.max((index ?? 0) + change, 0), points.length - 1));
  };

  return (
    <div>
      <div className="flex gap-2">
        <div className="relative w-12 h-40 text-xs text-text-muted tabular-nums" aria-hidden="true">
          {ticks.map((tick) => (
            <span key={tick} className="absolute right-0 -translate-y-1/2" style={{ top: `${y(tick)}%` }}>{compact.format(tick)}</span>
          ))}
        </div>
        <div
          role="img"
          aria-label={`${label}: ${points.length} periods from ${formatPeriod(points[0].timestamp!)}. Arrow keys read the values.`}
          tabIndex={0}
          className="relative flex-1 h-40 focus:outline-none focus-visible:ring-1 focus-visible:ring-accent-500"
          onPointerMove={follow}
          onPointerLeave={() => setActive(null)}
          onFocus={() => setActive((index) => index ?? points.length - 1)}
          onBlur={() => setActive(null)}
          onKeyDown={step}
        >
          {ticks.map((tick) => <div key={tick} className="absolute inset-x-0 h-px bg-border-subtle" style={{ top: `${y(tick)}%` }} />)}
          <svg className="absolute inset-0 w-full h-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none">
            <polyline
              points={points.map((point, i) => `${x(i)},${y(point.value)}`).join(' ')}
              fill="none" stroke={LINE} strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke"
            />
          </svg>
          {active !== null && <div className="absolute inset-y-0 w-px bg-border-default" style={{ left: `${x(active)}%` }} />}
          {points.map((point, i) => (points.length <= 31 || i === active) && (
            <div
              key={i}
              className="absolute w-2 h-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-surface-1"
              style={{ left: `${x(i)}%`, top: `${y(point.value)}%`, backgroundColor: LINE }}
            />
          ))}
          {active !== null && (
            <div
              role="status"
              className="absolute -top-2 z-10 px-2 py-1 bg-surface-3 rounded text-xs whitespace-nowrap pointer-events-none"
              style={x(active) > 50 ? { right: `calc(${100 - x(active)}% + 8px)` } : { left: `calc(${x(active)}% + 8px)` }}
            >
              <strong className="text-text-primary">{formatValue(points[active])}</strong>
              <span className="text-text-secondary"> {formatPeriod(points[active].timestamp!)}</span>
            </div>
          )}
        </div>
      </div>
      <div className="flex justify-between ml-14 mt-2 text-xs text-text-muted" aria-hidden="true">
        <span>{formatPeriod(points[0].timestamp!)}</span>
        {points.length > 1 && <span>{formatPeriod(points[points.length - 1].timestamp!)}</span>}
      </div>
    </div>
  );
}

function Bars({ points, names }: { points: AggregationDataPoint[]; names: string[] }) {
  // The currency already stands above the chart.
  const labels = names.filter((name) => !(name === 'currency' && points[0].value_exact !== undefined));
  const sorted = [...points].sort((a, b) => b.value - a.value);
  const max = Math.max(...points.map((point) => Math.abs(point.value)), 0) || 1;

  return (
    <div className="space-y-2 text-sm">
      {sorted.slice(0, MAX_BARS).map((point, index) => (
        <div key={index} className="grid grid-cols-[8rem_1fr] items-center gap-3 rounded hover:bg-surface-2" title={`${groupName(point, labels)}: ${formatValue(point)}`}>
          <span className="truncate text-text-secondary text-right">{groupName(point, labels)}</span>
          <span className="flex items-center gap-2">
            <span
              className="h-4 rounded-r"
              style={{ width: `${(Math.abs(point.value) / max) * 65}%`, minWidth: point.value === 0 ? 0 : 2, backgroundColor: LINE }}
            />
            <span className="text-text-primary whitespace-nowrap">{formatValue(point)}</span>
          </span>
        </div>
      ))}
      {sorted.length > MAX_BARS && <p className="text-xs text-text-muted">{sorted.length - MAX_BARS} smaller groups are in the table.</p>}
    </div>
  );
}

function ResultTable({ data, names, hasTime }: { data: AggregationDataPoint[]; names: string[]; hasTime: boolean }) {
  return (
    <div className="max-h-80 overflow-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="text-left text-text-muted border-b border-border-subtle">
            {hasTime && <th scope="col" className="py-2 pr-4 font-medium">Period</th>}
            {names.map((name) => <th key={name} scope="col" className="py-2 pr-4 font-medium">{humanize(name)}</th>)}
            <th scope="col" className="py-2 pr-4 font-medium text-right">Value</th>
            <th scope="col" className="py-2 font-medium text-right">Records</th>
          </tr>
        </thead>
        <tbody>
          {data.map((point, index) => (
            <tr key={index} className="border-b border-border-subtle last:border-0 text-text-secondary">
              {hasTime && <td className="py-2 pr-4">{point.timestamp ? formatPeriod(point.timestamp) : '—'}</td>}
              {names.map((name) => <td key={name} className="py-2 pr-4">{String(point.dimensions?.[name] ?? '—')}</td>)}
              <td className="py-2 pr-4 text-right tabular-nums text-text-primary">{formatValue(point)}</td>
              <td className="py-2 text-right tabular-nums">{formatNumber(point.count)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
