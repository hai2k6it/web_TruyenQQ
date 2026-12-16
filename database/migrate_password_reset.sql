BEGIN;

CREATE TABLE IF NOT EXISTS public.password_reset_tokens (
    user_id INTEGER PRIMARY KEY REFERENCES public.users(user_id) ON DELETE CASCADE,
    token_hash VARCHAR(64) NOT NULL UNIQUE,
    account_fingerprint VARCHAR(64) NOT NULL,
    requested_at TIMESTAMPTZ NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL
);

CREATE TABLE IF NOT EXISTS public.password_reset_limits (
    client_hash VARCHAR(64) PRIMARY KEY,
    window_started_at TIMESTAMPTZ NOT NULL,
    requests INTEGER NOT NULL
);

ALTER TABLE public.password_reset_tokens ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.password_reset_limits ENABLE ROW LEVEL SECURITY;

COMMIT;
