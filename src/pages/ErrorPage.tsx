import { Button } from '../shared/components/ui';

/** Shown instead of a page that crashed; without it the router prints the stack trace. */
export function ErrorPage() {
  return (
    <div role="alert" className="min-h-[50vh] flex flex-col items-center justify-center gap-4 p-6 text-center">
      <h1 className="text-2xl font-bold text-text-primary">Something went wrong</h1>
      <p className="text-text-muted">This page could not be shown.</p>
      <Button onClick={() => window.location.reload()}>Reload the page</Button>
    </div>
  );
}
