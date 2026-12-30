/** Description of a form, and the way between its values and the API. */

import type { ReactNode } from 'react';

export type Values = Record<string, unknown>;

export interface Option {
  value: string;
  label: string;
}

/** Choices loaded from another list endpoint. */
export interface Reference {
  path: string;
  /** Name of the rows in the answer. */
  key: string;
  params?: Values;
  label: (row: never) => string;
  /** Path of the current name in the record, for a choice that is not on the loaded page. */
  current?: string;
}

export interface CustomFieldProps {
  id: string;
  value: unknown;
  onChange: (value: unknown) => void;
  values: Values;
  setValues: (changes: Values) => void;
  /** Messages of the server for this field and everything below it. */
  errors: string[];
  isNew: boolean;
}

export interface Field {
  /** A dot reaches into an object: specs.cpu_cores */
  name: string;
  label: string;
  type?: 'text' | 'email' | 'url' | 'password' | 'textarea' | 'number' | 'date' | 'color' | 'select' | 'checkbox' | 'multiselect' | 'reference' | 'custom';
  required?: boolean;
  options?: Option[] | ((values: Values) => Option[]);
  reference?: Reference;
  render?: (props: CustomFieldProps) => ReactNode;
  /** Value in the form of a new record. */
  initial?: unknown;
  /** Cannot be changed later. */
  createOnly?: boolean;
  /** Fields whose choices depend on this one: a change here empties them. */
  resets?: string[];
  visible?: (values: Values) => boolean;
  step?: string;
  help?: string;
  placeholder?: string;
}

export const options = (...values: string[]): Option[] =>
  values.map((value) => ({ value, label: (value.charAt(0).toUpperCase() + value.slice(1)).replace(/_/g, ' ') }));

export const emptyValue = (field: Field): unknown =>
  field.type === 'checkbox' ? false : field.type === 'multiselect' ? [] : '';

export function read(source: unknown, path: string): unknown {
  return path.split('.').reduce<unknown>((value, key) => (value as Values | null | undefined)?.[key], source);
}

/** The values the form starts with, by field name. */
export function initialValues(fields: Field[], record: object | null): Values {
  return Object.fromEntries(fields.map((field) => {
    const parent = field.name.split('.').slice(0, -1).join('.');
    // An object that the record does not have yet starts like in a new record.
    const isNew = !record || (parent !== '' && !read(record, parent));
    let value = isNew ? field.initial : read(record, field.name);
    if (field.type === 'date' && typeof value === 'string') value = value.slice(0, 10);
    return [field.name, value ?? emptyValue(field)];
  }));
}

function toApi(field: Field, value: unknown): unknown {
  if (value === '') return field.required ? '' : null;
  if (field.type === 'multiselect' && (value as unknown[]).length === 0) return null;
  return field.type === 'number' ? Number(value) : value;
}

/** What to send: everything that was filled in for a new record, only the changes for an existing one. */
export function payload(fields: Field[], values: Values, record: object | null): Values {
  const build = (from: Values) => {
    const result: Values = {};
    for (const field of fields) {
      if (record ? field.createOnly : field.visible && !field.visible(values)) continue;
      const value = toApi(field, from[field.name]);
      if (!record && value === null) continue;
      const [top, ...rest] = field.name.split('.');
      if (rest.length === 0) result[top] = value;
      // Objects are replaced as a whole, so keep the parts that the form does not show.
      else result[top] = { ...(read(record, top) as object | null), ...(result[top] as object), [rest.join('.')]: value };
    }
    return result;
  };

  const now = build(values);
  if (!record) return now;
  const before = build(initialValues(fields, record));
  return Object.fromEntries(Object.entries(now).filter(([key, value]) => JSON.stringify(value) !== JSON.stringify(before[key])));
}
