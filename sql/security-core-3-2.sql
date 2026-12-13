-- Apply once before deployment. Existing sessions without a known expiry fail closed.
ALTER TABLE sessions ADD COLUMN sessionExpires BIGINT NOT NULL DEFAULT 0;
