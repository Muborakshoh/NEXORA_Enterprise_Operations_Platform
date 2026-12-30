/** Form fields for a question to the aggregation engine, with choices taken from the data sources. */

import { useEffect, useState } from 'react';
import { useAnalytics } from '../../../app/providers/AnalyticsProvider';
import { getErrorMessage } from '../../../core/api/client';
import type { DataSource, DataSourceField, TimeGranularity, TimeRange } from '../../../core/types/analytics';
import { humanize } from '../../format';
import { options, type Field, type Option, type Values } from '../records/fields';

/** The sources that the user may read. */
export function useDataSources(): { sources: DataSource[]; error: string | null } {
  const { dataSources, loadDataSources } = useAnalytics();
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let isCurrent = true;
    loadDataSources().then(
      () => { if (isCurrent) setError(null); },
      (err) => { if (isCurrent) setError(getErrorMessage(err)); },
    );
    return () => { isCurrent = false; };
  }, [loadDataSources]);

  return { sources: dataSources, error };
}

/** Choices among the fields of the source that the form has now. */
export const fieldsOf = (sources: DataSource[], accepts: (field: DataSourceField) => boolean) => (values: Values): Option[] =>
  (sources.find(({ id }) => id === values.data_source)?.schema.fields ?? [])
    .filter(accepts)
    .map(({ name }) => ({ value: name, label: humanize(name) }));

export const isMeasure = (field: DataSourceField) => field.role === 'measure';
const isDimension = (field: DataSourceField) => field.role === 'dimension' && !field.is_reference;

export const sourceField = (sources: DataSource[], resets: string[]): Field => ({
  name: 'data_source', label: 'Data source', type: 'select', required: true, createOnly: true, resets,
  options: sources.map(({ id, name }) => ({ value: id, label: name })),
});

export const AGGREGATIONS: Option[] = [
  { value: 'count', label: 'Number of records' }, { value: 'sum', label: 'Sum' }, { value: 'avg', label: 'Average' },
  { value: 'min', label: 'Minimum' }, { value: 'max', label: 'Maximum' },
];

export const metricField = (sources: DataSource[]): Field => ({
  name: 'metric', label: 'Measure', type: 'select', required: true, createOnly: true,
  options: fieldsOf(sources, isMeasure), visible: (values) => values.aggregation !== 'count' && values.aggregation !== '',
});

export const metricsField = (sources: DataSource[]): Field => ({
  name: 'metrics', label: 'Measures', type: 'multiselect', createOnly: true,
  options: fieldsOf(sources, isMeasure), help: 'Without a measure the records are counted.',
});

export const dimensionsField = (sources: DataSource[]): Field => ({
  name: 'dimensions', label: 'Group by', type: 'multiselect', createOnly: true, options: fieldsOf(sources, isDimension),
  help: 'Up to three. Money is always grouped by currency.',
});

export const granularityField: Field = {
  name: 'time_granularity', label: 'Per period', type: 'select', createOnly: true, options: options('day', 'week', 'month', 'quarter', 'year'),
};

export const RANGES: Option[] = [
  { value: '7 days', label: 'Last 7 days' }, { value: '30 days', label: 'Last 30 days' },
  { value: '90 days', label: 'Last 90 days' }, { value: '12 months', label: 'Last 12 months' },
];

export const rangeField: Field = {
  name: 'range', label: 'Time range', type: 'select', createOnly: true, options: RANGES, help: 'All time, when left empty.',
};

export function toTimeRange(range: unknown): TimeRange | undefined {
  if (!range) return undefined;
  const [amount, unit] = String(range).split(' ');
  return { type: 'relative', relative: { amount: Number(amount), unit: unit as 'days' | 'months' } };
}

/** The parts of a query that all forms share. */
export const toQuery = (data: Values) => ({
  dimensions: (data.dimensions as string[] | undefined) ?? [],
  time_granularity: data.time_granularity as TimeGranularity | undefined,
  time_range: toTimeRange(data.range),
});
