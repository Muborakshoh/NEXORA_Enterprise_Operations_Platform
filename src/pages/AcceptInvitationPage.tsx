import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../app/providers/AuthProvider';
import { apiClient, ApiClientError, getErrorMessage } from '../core/api/client';
import type { Role } from '../core/types/auth';
import { Button, ErrorAlert, Input } from '../shared/components/ui';

interface Preview {
  email: string;
  role: Role;
  organization_name: string;
}

/** Where the link of an invitation leads. The token is the part after the #. */
export function AcceptInvitationPage() {
  const { status, user, acceptInvitation, logout } = useAuth();
  const navigate = useNavigate();
  const token = useLocation().hash.slice(1);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [form, setForm] = useState({ name: '', password: '', password_confirmation: '' });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [error, setError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);

  useEffect(() => {
    let isCurrent = true;
    apiClient.post<Preview>('/auth/invitation', { token }).then(
      (answer) => { if (isCurrent) setPreview(answer); },
      (err) => {
        if (!isCurrent) return;
        setError(err instanceof ApiClientError && [404, 422].includes(err.statusCode)
          ? 'This invitation does not exist, has expired or was already used. Ask for a new one.'
          : getErrorMessage(err));
      },
    );
    return () => { isCurrent = false; };
  }, [token]);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setError(null);
    setIsSaving(true);
    try {
      await acceptInvitation({ token, ...form });
      navigate('/', { replace: true });
    } catch (err) {
      const details = err instanceof ApiClientError ? err.details ?? {} : {};
      setErrors(details);
      if (!['name', 'password'].some((field) => details[field])) setError(getErrorMessage(err));
      setIsSaving(false);
    }
  };

  const field = (name: keyof typeof form, label: string, type: string, autoComplete: string) => (
    <Input
      label={label}
      type={type}
      autoComplete={autoComplete}
      required
      value={form[name]}
      onChange={(e) => setForm((prev) => ({ ...prev, [name]: e.target.value }))}
      error={errors[name]?.join(' ')}
    />
  );

  let content: ReactNode;
  if (status === 'loading' || (!preview && !error)) {
    content = <p role="status" className="text-text-muted">Loading...</p>;
  } else if (status !== 'anonymous') {
    content = (
      <>
        <p className="text-text-secondary">
          You are signed in{user && ` as ${user.email}`}. An invitation creates a new account, so sign out first.
        </p>
        <Button onClick={() => void logout()}>Sign out</Button>
      </>
    );
  } else if (preview) {
    content = (
      <form onSubmit={submit} className="space-y-4">
        <p className="text-text-secondary">
          You are invited to <strong className="text-text-primary">{preview.organization_name}</strong> as {preview.role}.
          Your account will use {preview.email}.
        </p>
        <ErrorAlert message={error} />
        {field('name', 'Full name', 'text', 'name')}
        {field('password', 'Password', 'password', 'new-password')}
        <p className="text-xs text-text-muted">At least 8 characters with an uppercase letter, a lowercase letter and a number.</p>
        {field('password_confirmation', 'Confirm password', 'password', 'new-password')}
        <Button type="submit" className="w-full" disabled={isSaving}>{isSaving ? 'Creating account…' : 'Create account'}</Button>
      </form>
    );
  } else {
    content = <ErrorAlert message={error} />;
  }

  return (
    <div className="min-h-screen flex items-center justify-center bg-surface-0 p-4">
      <div className="max-w-md w-full bg-surface-1 border border-border-subtle rounded-lg p-8 space-y-6">
        <h1 className="text-2xl font-bold text-text-primary">Join NEXORA</h1>
        {content}
        {status === 'anonymous' && (
          <p className="text-sm text-text-muted">
            Already have an account? <Link to="/login" className="text-accent-500">Sign in</Link>
          </p>
        )}
      </div>
    </div>
  );
}
