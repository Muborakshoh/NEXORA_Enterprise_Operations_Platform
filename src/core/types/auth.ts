export type Role = 'owner' | 'admin' | 'member' | 'viewer';

type Module = 'crm' | 'finance' | 'inventory' | 'infrastructure' | 'analytics' | 'ai' | 'security' | 'members';

/** Mirrors App\Enums\Permission on the server, which is what enforces it. */
export type Permission = `${Module}.view` | `${Module}.manage` | 'ai.use' | 'audit.view';

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  organization_id: string | null;
  role: Role | null;
  permissions: Permission[];
}

/** Response of POST /auth/login and POST /auth/register. */
export interface AuthSession {
  user: AuthUser;
  token: string;
  expires_at: string;
}

export interface InvitationAcceptance {
  token: string;
  name: string;
  password: string;
  password_confirmation: string;
}

export interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  organization_name: string;
}
