import { useEffect, useRef } from 'react';
import { AlertCircle } from 'lucide-react';

interface ErrorAlertProps {
  message: string | null;
  onRetry?: () => void;
  onDismiss?: () => void;
}

export function ErrorAlert({ message, onRetry, onDismiss }: ErrorAlertProps) {
  const element = useRef<HTMLDivElement>(null);

  // The action can be far down the page, out of sight of the message.
  useEffect(() => {
    if (message) element.current?.scrollIntoView?.({ block: 'nearest' });
  }, [message]);

  if (!message) return null;

  return (
    <div ref={element} role="alert" className="flex items-center gap-3 p-3 bg-red-500/10 border border-red-500/20 rounded-lg text-sm text-red-500">
      <AlertCircle className="w-4 h-4 flex-shrink-0" />
      <span className="flex-1">{message}</span>
      {onRetry && <button onClick={onRetry} className="font-medium hover:underline">Try again</button>}
      {onDismiss && <button onClick={onDismiss} className="font-medium hover:underline">Dismiss</button>}
    </div>
  );
}
