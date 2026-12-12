ALTER TABLE content_items ADD COLUMN social_account_id INTEGER REFERENCES social_accounts(id);

CREATE TABLE publication_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    content_id INTEGER NOT NULL REFERENCES content_items(id),
    account_id INTEGER REFERENCES social_accounts(id),
    actor_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    action TEXT NOT NULL CHECK (action IN ('scheduled', 'unscheduled', 'published', 'failed', 'retried', 'cancelled')),
    from_status TEXT NOT NULL,
    to_status TEXT NOT NULL,
    scheduled_for INTEGER,
    url TEXT NOT NULL DEFAULT '',
    note TEXT NOT NULL DEFAULT '',
    created_at INTEGER NOT NULL
);
CREATE INDEX publication_logs_recent ON publication_logs(created_at DESC, id DESC);
CREATE INDEX publication_logs_content ON publication_logs(content_id, id DESC);

CREATE TABLE brand_profiles (
    company_id INTEGER PRIMARY KEY REFERENCES companies(id),
    tagline TEXT NOT NULL DEFAULT '',
    voice TEXT NOT NULL DEFAULT '',
    audience TEXT NOT NULL DEFAULT '',
    pillars TEXT NOT NULL DEFAULT '',
    do_words TEXT NOT NULL DEFAULT '',
    dont_words TEXT NOT NULL DEFAULT '',
    hashtags TEXT NOT NULL DEFAULT '',
    website TEXT NOT NULL DEFAULT '',
    primary_color TEXT NOT NULL DEFAULT '',
    secondary_color TEXT NOT NULL DEFAULT '',
    version INTEGER NOT NULL DEFAULT 1,
    updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    updated_at INTEGER NOT NULL
);
