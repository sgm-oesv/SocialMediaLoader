-- SocialMediaLoader — Schema für SQLite (lokale Tests / Entwicklung)
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  created_at TEXT NOT NULL,
  last_login TEXT
);

CREATE TABLE IF NOT EXISTS settings (
  `key` TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS feeds (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  network TEXT NOT NULL,
  label TEXT NOT NULL,
  identifier TEXT NOT NULL,
  enabled INTEGER NOT NULL DEFAULT 1,
  last_fetch TEXT,
  last_error TEXT,
  sort_order INTEGER NOT NULL DEFAULT 0,
  UNIQUE (network, identifier)
);

CREATE TABLE IF NOT EXISTS items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  feed_id INTEGER NOT NULL REFERENCES feeds(id) ON DELETE CASCADE,
  external_id TEXT NOT NULL,
  author_name TEXT,
  author_handle TEXT,
  author_avatar TEXT,
  content TEXT,
  permalink TEXT,
  image_url TEXT,
  published_at TEXT,
  likes INTEGER,
  raw TEXT,
  fetched_at TEXT NOT NULL,
  UNIQUE (feed_id, external_id)
);
CREATE INDEX IF NOT EXISTS idx_pub ON items (feed_id, published_at);

CREATE TABLE IF NOT EXISTS widgets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  token TEXT NOT NULL UNIQUE,
  feeds_json TEXT NOT NULL,
  layout TEXT NOT NULL DEFAULT 'list',
  theme TEXT NOT NULL DEFAULT 'light',
  items_per_page INTEGER NOT NULL DEFAULT 10,
  show_avatar INTEGER NOT NULL DEFAULT 1,
  show_images INTEGER NOT NULL DEFAULT 1,
  show_likes INTEGER NOT NULL DEFAULT 1,
  show_network INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS login_throttle (
  ip TEXT PRIMARY KEY,
  fails INTEGER NOT NULL DEFAULT 0,
  blocked_until TEXT
);
