-- Reusable caption/brief templates. company_id NULL means the template is shared by every company.
CREATE TABLE content_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    company_id INTEGER REFERENCES companies(id),
    owner_id INTEGER NOT NULL REFERENCES users(id),
    name TEXT NOT NULL,
    platform TEXT NOT NULL DEFAULT 'content',
    format TEXT NOT NULL DEFAULT 'unspecified',
    body TEXT NOT NULL,
    hashtags TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'archived')),
    usage_count INTEGER NOT NULL DEFAULT 0,
    version INTEGER NOT NULL DEFAULT 1,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
CREATE INDEX content_templates_company ON content_templates(company_id, status);

-- Review decisions and submissions for the approval workflow, newest last.
CREATE TABLE content_reviews (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    content_id INTEGER NOT NULL REFERENCES content_items(id),
    actor_id INTEGER NOT NULL REFERENCES users(id),
    action TEXT NOT NULL CHECK (action IN ('submitted', 'approved', 'revision_requested')),
    from_status TEXT NOT NULL,
    to_status TEXT NOT NULL,
    note TEXT NOT NULL DEFAULT '',
    created_at INTEGER NOT NULL
);
CREATE INDEX content_reviews_content ON content_reviews(content_id, id);
