import { useMemo, useState } from 'react';
import { Copy } from 'lucide-react';
import { useAuth } from '../../app/providers/AuthProvider';
import type { Invitation } from '../../core/types/business';
import { ResourcePage, type ResourceConfig } from '../../shared/components/records';
import { Primary } from '../../shared/components/records/common';
import { Button, Input, Modal } from '../../shared/components/ui';
import { formatDateTime, humanize } from '../../shared/format';
import { assignableRoles, ROLE_HELP } from './roles';

export function InvitationsPage() {
  const { user } = useAuth();
  const [created, setCreated] = useState<Invitation | null>(null);
  const [isCopied, setIsCopied] = useState(false);

  const config = useMemo((): ResourceConfig<Invitation> => ({
    path: '/organization/invitations',
    listKey: 'invitations',
    title: 'Invitations',
    singular: 'Invitation',
    description: 'People who may join your organization',
    manage: 'members.manage',
    search: false,
    columns: [
      { header: 'Email', render: (row) => <Primary>{row.email}</Primary> },
      { header: 'Role', render: (row) => humanize(row.role) },
      { header: 'Invited by', render: (row) => row.inviter?.name ?? '—' },
      { header: 'Valid until', render: (row) => <Primary note={new Date(row.expires_at) < new Date() && 'Expired'}>{formatDateTime(row.expires_at)}</Primary> },
    ],
    fields: [
      { name: 'email', label: 'Email', type: 'email', required: true },
      { name: 'role', label: 'Role', type: 'select', options: assignableRoles(user?.role), required: true, initial: 'member', help: ROLE_HELP },
    ],
    canEdit: false,
    remove: { label: 'Revoke', confirm: (row) => `Revoke the invitation of ${row.email}? The link stops working.` },
    onCreated: (row) => {
      setIsCopied(false);
      setCreated(row);
    },
  }), [user?.role]);

  // After the #, so that the token reaches neither the server's logs nor a Referer header.
  const link = created?.token ? `${window.location.origin}/accept-invitation#${created.token}` : '';

  return (
    <>
      <ResourcePage config={config} />
      <Modal isOpen={created !== null} onClose={() => setCreated(null)} title="Invitation created">
        <div className="space-y-4">
          <p className="text-text-secondary">
            Send this link to {created?.email} yourself: the platform does not send e-mail. It is shown only now and works once.
          </p>
          <Input label="Link" readOnly value={link} onFocus={(e) => e.target.select()} />
          <Button
            icon={<Copy className="w-4 h-4" />}
            // Without HTTPS the browser has no clipboard; the link can still be selected.
            onClick={() => void navigator.clipboard?.writeText(link).then(() => setIsCopied(true), () => undefined)}
          >
            {isCopied ? 'Copied' : 'Copy link'}
          </Button>
        </div>
      </Modal>
    </>
  );
}
