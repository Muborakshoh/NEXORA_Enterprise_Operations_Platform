import type { Role } from '../../core/types/auth';
import { options } from '../../shared/components/records/fields';

/** Like Role::governs on the server: only owners decide about owners and admins. */
export function assignableRoles(role: Role | null | undefined) {
  if (role === 'owner') return options('viewer', 'member', 'admin', 'owner');
  if (role === 'admin') return options('viewer', 'member');
  return [];
}

export const ROLE_HELP =
  'Viewers read, members also change business data and use AI, admins also manage security, AI and members, owners also manage admins.';
