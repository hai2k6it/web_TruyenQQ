BEGIN;

ALTER TABLE public.orders
    ADD COLUMN IF NOT EXISTS payos_payment_link_id VARCHAR(64),
    ADD COLUMN IF NOT EXISTS payos_checkout_url VARCHAR(1000),
    ADD COLUMN IF NOT EXISTS payos_qr_code VARCHAR(2000),
    ADD COLUMN IF NOT EXISTS payos_paid_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS payos_transaction_ref VARCHAR(100);

CREATE UNIQUE INDEX IF NOT EXISTS ux_orders_payos_transaction
    ON public.orders(payos_transaction_ref) WHERE payos_transaction_ref IS NOT NULL;

COMMIT;
