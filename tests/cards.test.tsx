import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { ReportCard } from '../src/shared/components/analytics';
import { AssistantCard, ToolCard } from '../src/shared/components/ai';

// The API stores these JSON fields as null when the client leaves them out.
const base = { id: '1', name: 'Bare record', description: null, created_at: '2026-01-01T00:00:00Z', updated_at: '2026-01-01T00:00:00Z' };

describe('cards of records with empty optional fields', () => {
  it.each([
    ['report', <ReportCard key="r" report={{ ...base, type: 'custom', format: null } as never} />],
    ['assistant', <AssistantCard key="a" assistant={{ ...base, model: 'm', capabilities: null, config: null } as never} />],
    ['tool', <ToolCard key="t" tool={{ ...base, category: 'analysis', parameters: null } as never} />],
  ])('renders a %s', (_, card) => {
    render(card);
    expect(screen.getByText('Bare record')).toBeInTheDocument();
  });
});
