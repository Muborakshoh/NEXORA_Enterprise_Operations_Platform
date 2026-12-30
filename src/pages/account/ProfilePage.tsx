import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../app/providers/AuthProvider';
import { apiClient, ApiClientError } from '../../core/api/client';
import { Facts } from '../../shared/components/records/common';
import { Button, Card, ErrorAlert, Input } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { humanize } from '../../shared/format';

const EMPTY = { current_password: '', password: '', password_confirmation: '' };

export function ProfilePage() {
  const { user, rename } = useAuth();
  const [name, setName] = useState(user?.name ?? '');
  const [passwords, setPasswords] = useState(EMPTY);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [done, setDone] = useState<string | null>(null);
  const renaming = useAction();
  const changing = useAction();

  const saveName = (event: FormEvent) => {
    event.preventDefault();
    setDone(null);
    return renaming.run(async () => {
      await rename(name);
      setDone('Your name was saved.');
    });
  };

  const savePassword = (event: FormEvent) => {
    event.preventDefault();
    setDone(null);
    setErrors({});
    return changing.run(async () => {
      try {
        await apiClient.put('/auth/password', passwords);
      } catch (err) {
        if (!(err instanceof ApiClientError) || !err.details) throw err;
        setErrors(err.details);
        return;
      }
      setPasswords(EMPTY);
      setDone('Your password was changed. All other sessions were signed out.');
    });
  };

  const password = (field: keyof typeof EMPTY, label: string, autoComplete: string) => (
    <Input
      label={label}
      type="password"
      autoComplete={autoComplete}
      required
      value={passwords[field]}
      onChange={(e) => setPasswords((prev) => ({ ...prev, [field]: e.target.value }))}
      error={errors[field]?.join(' ')}
    />
  );

  return (
    <div className="max-w-xl space-y-6">
      <h1 className="text-2xl font-bold text-text-primary">Profile</h1>
      {done && <p role="status" className="p-3 bg-surface-2 border border-border-subtle rounded-lg text-sm text-text-secondary">{done}</p>}

      <Card>
        <form onSubmit={saveName} className="space-y-4">
          <Facts rows={[['Email', user?.email], ['Role', humanize(user?.role)]]} />
          <ErrorAlert message={renaming.error} />
          <Input label="Name" autoComplete="name" required maxLength={255} value={name} onChange={(e) => setName(e.target.value)} />
          <Button type="submit" disabled={renaming.isRunning || name.trim() === '' || name === user?.name}>Save name</Button>
        </form>
      </Card>

      <Card>
        <form onSubmit={savePassword} className="space-y-4">
          <h2 className="text-lg font-semibold text-text-primary">Password</h2>
          <ErrorAlert message={changing.error} />
          {password('current_password', 'Current password', 'current-password')}
          {password('password', 'New password', 'new-password')}
          <p className="text-xs text-text-muted">At least 8 characters with an uppercase letter, a lowercase letter and a number.</p>
          {password('password_confirmation', 'Confirm new password', 'new-password')}
          <Button type="submit" disabled={changing.isRunning}>Change password</Button>
        </form>
      </Card>

      <p className="text-sm text-text-muted">
        See where you are signed in under <Link to="/security/sessions" className="text-accent-500 hover:underline">Sessions</Link>.
      </p>
    </div>
  );
}
