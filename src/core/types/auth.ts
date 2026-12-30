export interface AuthUser {
  id: string;
  name: string;
  email: string;
  organization_id: string | null;
}

/** Response of POST /auth/login and POST /auth/register. */
export interface AuthSession {
  user: AuthUser;
  token: string;
  expires_at: string;
}

export interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  organization_name: string;
}
