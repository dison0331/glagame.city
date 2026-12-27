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
  two_factor_method TEXT NOT NULL DEFAULT 'none',
  totp_secret TEXT,
  totp_last_step INTEGER,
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

CREATE TABLE IF NOT EXISTS gc_email_codes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  purpose TEXT NOT NULL,
  code_hash TEXT NOT NULL,
  ip TEXT NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  expires_at TEXT NOT NULL,
  used_at TEXT,
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_gc_email_codes_email ON gc_email_codes(email, purpose);
CREATE INDEX IF NOT EXISTS idx_gc_email_codes_ip ON gc_email_codes(ip, created_at);

CREATE TABLE IF NOT EXISTS gc_login_devices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  device_hash TEXT NOT NULL,
  name TEXT NOT NULL,
  user_agent TEXT,
  ip TEXT,
  two_factor_verified INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  last_seen_at TEXT NOT NULL,
  last_login_at TEXT,
  UNIQUE(user_id, device_hash),
  FOREIGN KEY(user_id) REFERENCES gc_users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_gc_login_devices_user ON gc_login_devices(user_id);

CREATE TABLE IF NOT EXISTS gc_user_sessions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  device_id INTEGER,
  session_hash TEXT NOT NULL UNIQUE,
  ip TEXT,
  user_agent TEXT,
  created_at TEXT NOT NULL,
  last_seen_at TEXT NOT NULL,
  expires_at TEXT NOT NULL,
  revoked_at TEXT,
  FOREIGN KEY(user_id) REFERENCES gc_users(id) ON DELETE CASCADE,
  FOREIGN KEY(device_id) REFERENCES gc_login_devices(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_gc_user_sessions_user ON gc_user_sessions(user_id);
CREATE INDEX IF NOT EXISTS idx_gc_user_sessions_device ON gc_user_sessions(device_id);

CREATE TABLE IF NOT EXISTS gc_ip_blocks (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ip TEXT NOT NULL UNIQUE,
  type TEXT NOT NULL,
  reason TEXT,
  expires_at TEXT,
  created_by INTEGER,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_gc_ip_blocks_ip ON gc_ip_blocks(ip);

CREATE TABLE IF NOT EXISTS gc_risk_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ip TEXT,
  event TEXT NOT NULL,
  detail TEXT,
  user_id INTEGER,
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_gc_risk_logs_ip ON gc_risk_logs(ip, created_at);
CREATE INDEX IF NOT EXISTS idx_gc_risk_logs_event ON gc_risk_logs(event, created_at);
