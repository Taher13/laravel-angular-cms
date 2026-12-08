/** `response()->return($array)` envelope (MIGRATION.md §2.1.1). */
export interface ActionEnvelope<T> {
  result: { status: boolean } & T;
}

/** `response()->item($item, $transformer)` envelope (MIGRATION.md §2.1.2). */
export interface ItemEnvelope<T> {
  status: boolean;
  result: T;
}

/** JWT middleware / auth controller error envelope (MIGRATION.md §2.1.5). */
export interface JwtErrorEnvelope {
  status: false;
  status_code: number;
  message: 'token_not_provided' | 'token_invalid' | 'token_expired' | 'user_not_found' | string;
}

/** Application exception envelope (MIGRATION.md §2.1.6). */
export interface AppErrorEnvelope {
  result: { status: false; code: number; message: string };
}

export interface User {
  id: number;
  email: string;
  lastname: string;
  firstname: string;
  phone: string | null;
  active: boolean;
  ip: string | null;
  timezone: string | null;
  last_login_at: string | null;
  created_at: string;
  updated_at: string;
}
