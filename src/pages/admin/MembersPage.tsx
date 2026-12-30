import { useMemo } from 'react';
import { useAuth } from '../../app/providers/AuthProvider';
import { apiClient } from '../../core/api/client';
import type { Member } from '../../core/types/business';
import { ResourcePage, type ResourceConfig } from '../../shared/components/records';
import { Primary } from '../../shared/components/records/common';
import { formatDateTime, humanize } from '../../shared/format';
import { assignableRoles, ROLE_HELP } from './roles';

export function MembersPage() {
  const { user } = useAuth();

  const config = useMemo((): ResourceConfig<Member> => {
    const roles = assignableRoles(user?.role);
    // The server decides; this only hides what it would refuse.
    const isGoverned = (row: Member) => row.id !== user?.id && roles.some(({ value }) => value === row.role);

    return {
      path: '/organization/members',
      listKey: 'members',
      title: 'Members',
      singular: 'Member',
      description: 'People in your organization and what they may do',
      manage: 'members.manage',
      search: false,
      columns: [
        { header: 'Name', render: (row) => <Primary note={row.email}>{row.name}{row.id === user?.id && ' (you)'}</Primary> },
        { header: 'Role', render: (row) => humanize(row.role) },
        { header: 'Joined', render: (row) => formatDateTime(row.joined_at) },
        { header: 'Last sign-in', render: (row) => formatDateTime(row.last_login_at) },
      ],
      actions: [{
        label: 'Change role',
        visible: isGoverned,
        form: {
          submitLabel: 'Save',
          fields: (row) => [{ name: 'role', label: `Role of ${row.name}`, type: 'select', options: roles, required: true, initial: row.role, help: ROLE_HELP }],
        },
        run: (row, data) => apiClient.patch(`/organization/members/${row.id}`, data),
      }],
      remove: {
        label: 'Remove',
        visible: isGoverned,
        confirm: (row) => `Remove ${row.name} from the organization? They lose access at once; their records stay.`,
      },
    };
  }, [user]);

  return <ResourcePage config={config} />;
}
