-- 雾港·纸月 — 用户表（SQLite 版）
-- 说明：使用 SQLite 驱动时后端会自动建表；此文件仅作结构与审计参考。

CREATE TABLE IF NOT EXISTS gc_users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid TEXT NOT NULL UNIQUE,
  username TEXT NOT NULL UNIQUE,
  email TEXT UNIQUE,
  password_hash TEXT,
  display_name TEXT NOT NULL,
  description TEXT,
  role TEXT NOT NULL DEFAULT 'user',
  status TEXT NOT NULL DEFAULT 'active',
  email_verified INTEGER NOT NULL DEFAULT 0,
  last_login_at TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_gc_users_role ON gc_users(role);
CREATE INDEX IF NOT EXISTS idx_gc_users_status ON gc_users(status);

CREATE TABLE IF NOT EXISTS gc_user_identities (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  provider TEXT NOT NULL,
  issuer TEXT NOT NULL,
  subject TEXT NOT NULL,
  email TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE(provider, issuer, subject),
  FOREIGN KEY(user_id) REFERENCES gc_users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_gc_user_identities_user ON gc_user_identities(user_id);
