-- {ID}, {LONG} and {END} are replaced for SQLite or MySQL. Times are ISO 8601 text in UTC.
CREATE TABLE states (id {ID}, name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL UNIQUE, created_at VARCHAR(30) NOT NULL) {END};

CREATE TABLE cities (
  id {ID}, state_id INTEGER NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft', has_office INTEGER NOT NULL DEFAULT 0, sort_order INTEGER NOT NULL DEFAULT 0,
  created_at VARCHAR(30) NOT NULL, updated_at VARCHAR(30) NOT NULL,
  UNIQUE (state_id, slug), FOREIGN KEY (state_id) REFERENCES states(id)
) {END};

CREATE TABLE services (
  id {ID}, name VARCHAR(100) NOT NULL, slug VARCHAR(100) NOT NULL UNIQUE, summary VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'draft', sort_order INTEGER NOT NULL DEFAULT 0, updated_at VARCHAR(30) NOT NULL
) {END};

CREATE TABLE pages (
  id {ID}, page_key VARCHAR(150) NOT NULL UNIQUE, service_id INTEGER UNIQUE, city_id INTEGER UNIQUE,
  title VARCHAR(200) NOT NULL, meta_title VARCHAR(200) NOT NULL, meta_description VARCHAR(300) NOT NULL,
  intro {LONG} NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'published', updated_at VARCHAR(30) NOT NULL,
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
  FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE CASCADE
) {END};

CREATE TABLE page_sections (
  id {ID}, page_id INTEGER NOT NULL, sort_order INTEGER NOT NULL, heading VARCHAR(250) NOT NULL, body_md {LONG} NOT NULL,
  FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
) {END};

CREATE TABLE page_faqs (
  id {ID}, page_id INTEGER NOT NULL, sort_order INTEGER NOT NULL, question VARCHAR(300) NOT NULL, answer_md {LONG} NOT NULL,
  FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
) {END};

CREATE TABLE admins (
  id {ID}, username VARCHAR(60) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(12) NOT NULL,
  active INTEGER NOT NULL DEFAULT 1, failed_logins INTEGER NOT NULL DEFAULT 0, locked_until VARCHAR(30),
  created_at VARCHAR(30) NOT NULL
) {END};

CREATE TABLE sessions (
  token_hash VARCHAR(64) PRIMARY KEY, admin_id INTEGER NOT NULL, csrf_token VARCHAR(64) NOT NULL,
  expires_at VARCHAR(30) NOT NULL, last_seen_at VARCHAR(30) NOT NULL,
  FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) {END};

CREATE TABLE audit_logs (
  id {ID}, admin_id INTEGER, action VARCHAR(40) NOT NULL, entity VARCHAR(30) NOT NULL, entity_id VARCHAR(40),
  details {LONG}, created_at VARCHAR(30) NOT NULL, FOREIGN KEY (admin_id) REFERENCES admins(id)
) {END};
CREATE INDEX idx_audit_entity ON audit_logs(entity, entity_id);

CREATE TABLE bookings (
  id {ID}, reference VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL, phone VARCHAR(20) NOT NULL,
  email VARCHAR(120), service_type VARCHAR(80), preferred_date VARCHAR(10),
  requirements {LONG}, source VARCHAR(20) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'new',
  created_at VARCHAR(30) NOT NULL, updated_at VARCHAR(30) NOT NULL
) {END};
CREATE INDEX idx_bookings_created ON bookings(created_at);
CREATE INDEX idx_bookings_status ON bookings(status, created_at);
CREATE INDEX idx_bookings_phone ON bookings(phone);

CREATE TABLE booking_notes (
  id {ID}, booking_id INTEGER NOT NULL, admin_id INTEGER NOT NULL, note {LONG} NOT NULL, created_at VARCHAR(30) NOT NULL,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE, FOREIGN KEY (admin_id) REFERENCES admins(id)
) {END};

CREATE TABLE media (
  id {ID}, kind VARCHAR(12) NOT NULL, filename VARCHAR(60) UNIQUE, url VARCHAR(200), alt VARCHAR(200) NOT NULL DEFAULT '',
  caption VARCHAR(300) NOT NULL DEFAULT '', width INTEGER, height INTEGER, size_bytes INTEGER, created_by INTEGER,
  created_at VARCHAR(30) NOT NULL, FOREIGN KEY (created_by) REFERENCES admins(id)
) {END};

CREATE TABLE blog_categories (id {ID}, name VARCHAR(60) NOT NULL, slug VARCHAR(100) NOT NULL UNIQUE) {END};

CREATE TABLE blogs (
  id {ID}, title VARCHAR(150) NOT NULL, slug VARCHAR(100) NOT NULL UNIQUE, excerpt VARCHAR(300) NOT NULL DEFAULT '',
  body_md {LONG} NOT NULL, category_id INTEGER, featured_media_id INTEGER, meta_title VARCHAR(200),
  meta_description VARCHAR(300), status VARCHAR(12) NOT NULL DEFAULT 'draft', published_at VARCHAR(30),
  created_at VARCHAR(30) NOT NULL, updated_at VARCHAR(30) NOT NULL,
  FOREIGN KEY (category_id) REFERENCES blog_categories(id) ON DELETE SET NULL,
  FOREIGN KEY (featured_media_id) REFERENCES media(id) ON DELETE SET NULL
) {END};
CREATE INDEX idx_blogs_status ON blogs(status, published_at);

CREATE TABLE reviews (
  id {ID}, author VARCHAR(80) NOT NULL, rating INTEGER NOT NULL, body {LONG} NOT NULL, source VARCHAR(100) NOT NULL,
  review_date VARCHAR(10), status VARCHAR(12) NOT NULL DEFAULT 'pending', created_at VARCHAR(30) NOT NULL,
  city VARCHAR(60), email VARCHAR(120), photo VARCHAR(60)
) {END};
CREATE INDEX idx_reviews_status ON reviews(status);

CREATE TABLE redirects (
  id {ID}, from_path VARCHAR(190) NOT NULL UNIQUE, to_path VARCHAR(190) NOT NULL, status_code INTEGER NOT NULL DEFAULT 301
) {END};

CREATE TABLE settings (`key` VARCHAR(60) PRIMARY KEY, value {LONG} NOT NULL, updated_at VARCHAR(30) NOT NULL) {END};
