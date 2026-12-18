-- X-Productions: database schema (MariaDB 10.4)
--
-- Nine tables. Run against an EMPTY database that has already been selected;
-- this file deliberately contains no CREATE DATABASE, USE or DROP statement, so
-- the same file builds both the test database and the real one.
--
-- Times in *_at / held_until columns are UTC. events.event_date and
-- events.start_time are Cairo local time, exactly as shown to customers.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION';
SET SESSION time_zone = '+00:00';

-- 1. Accounts
CREATE TABLE users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name      VARCHAR(100) NOT NULL,
  email          VARCHAR(254) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  CONSTRAINT chk_users_name CHECK (CHAR_LENGTH(TRIM(full_name)) >= 2)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Event categories
CREATE TABLE categories (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug        VARCHAR(30) NOT NULL,
  name        VARCHAR(50) NOT NULL,          -- filter button text
  label       VARCHAR(30) NOT NULL,          -- default label on an event
  sort_order  TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_slug (slug),
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Events (never deleted; deleted_at hides them)
CREATE TABLE events (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug               VARCHAR(80) NOT NULL,
  category_id        INT UNSIGNED NOT NULL,
  category_label     VARCHAR(30) NULL,       -- overrides categories.label
  name               VARCHAR(150) NOT NULL,
  artist             VARCHAR(150) NOT NULL DEFAULT '',
  city               VARCHAR(80) NOT NULL DEFAULT 'Cairo',
  venue              VARCHAR(150) NOT NULL,
  venue_note         VARCHAR(255) NULL,
  doors_info         VARCHAR(255) NULL,
  event_date         DATE NOT NULL,
  start_time         TIME NOT NULL,
  description        TEXT NOT NULL,          -- paragraphs separated by a blank line
  image              VARCHAR(500) NULL,
  status             ENUM('on-sale','sold-out','draft') NOT NULL DEFAULT 'on-sale',
  featured_position  TINYINT UNSIGNED NULL,
  deleted_at         DATETIME NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_events_slug (slug),
  UNIQUE KEY uq_events_featured (featured_position),
  KEY ix_events_public (deleted_at, status, event_date),
  CONSTRAINT fk_events_category FOREIGN KEY (category_id) REFERENCES categories (id),
  CONSTRAINT chk_events_featured CHECK (featured_position IS NULL OR featured_position BETWEEN 1 AND 3),
  CONSTRAINT chk_events_deleted_featured CHECK (deleted_at IS NULL OR featured_position IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Event schedule rows
CREATE TABLE event_program_items (
  event_id    INT UNSIGNED NOT NULL,
  position    TINYINT UNSIGNED NOT NULL,
  time_label  VARCHAR(20) NOT NULL,
  title       VARCHAR(150) NOT NULL,
  PRIMARY KEY (event_id, position),
  CONSTRAINT fk_program_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Ticket types (the frontend calls these "tiers"; never deleted)
CREATE TABLE ticket_types (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id            INT UNSIGNED NOT NULL,
  code                VARCHAR(60) NOT NULL,
  name                VARCHAR(80) NOT NULL,
  note                VARCHAR(150) NOT NULL DEFAULT '',
  price_egp           INT UNSIGNED NOT NULL,
  quantity_total      INT UNSIGNED NOT NULL,
  quantity_available  INT UNSIGNED NOT NULL,
  position            TINYINT UNSIGNED NOT NULL,
  deleted_at          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ticket_types_code (event_id, code),
  CONSTRAINT fk_ticket_types_event FOREIGN KEY (event_id) REFERENCES events (id),
  CONSTRAINT chk_ticket_types_price CHECK (price_egp >= 1),
  CONSTRAINT chk_ticket_types_stock CHECK (quantity_available <= quantity_total)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Bookings
--    stock_reserved = 1 means this booking's tickets are subtracted from
--    ticket_types.quantity_available.
--    held, approved: reserved. rejected, expired, replaced: released.
--    pending: reserved, except a late screenshot when the tickets were gone.
--    'expired' ran out of time and may still be paid; 'replaced' was swapped for
--    another choice of tickets and may not. Event details are read from events.
--    One active hold per user per event is kept by the website, which locks the
--    user's row before it makes a hold.
CREATE TABLE bookings (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code              CHAR(12) NOT NULL,       -- XP-XXXX-NNNN
  user_id           INT UNSIGNED NOT NULL,
  event_id          INT UNSIGNED NOT NULL,
  status            ENUM('held','pending','approved','rejected','expired','replaced') NOT NULL,
  stock_reserved    BOOLEAN NOT NULL,
  total_egp         INT UNSIGNED NOT NULL,
  idempotency_key   CHAR(36) NOT NULL,
  held_until        DATETIME NULL,
  submitted_at      DATETIME NULL,
  reviewed_by       INT UNSIGNED NULL,
  reviewed_at       DATETIME NULL,
  rejection_reason  VARCHAR(100) NULL,
  refund_status     ENUM('none','due','refunded') NOT NULL DEFAULT 'none',
  refunded_by       INT UNSIGNED NULL,
  refunded_at       DATETIME NULL,
  ticket_token      CHAR(32) NULL,
  checked_in_at     DATETIME NULL,
  checked_in_by     INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bookings_code (code),
  UNIQUE KEY uq_bookings_token (ticket_token),
  UNIQUE KEY uq_bookings_idempotency (user_id, idempotency_key),
  KEY ix_bookings_user (user_id, created_at),
  KEY ix_bookings_hold (user_id, event_id, status),
  KEY ix_bookings_expiry (status, held_until),
  KEY ix_bookings_event (event_id, status),
  CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_bookings_event FOREIGN KEY (event_id) REFERENCES events (id),
  CONSTRAINT fk_bookings_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id),
  CONSTRAINT fk_bookings_refunder FOREIGN KEY (refunded_by) REFERENCES users (id),
  CONSTRAINT fk_bookings_checker FOREIGN KEY (checked_in_by) REFERENCES users (id),
  CONSTRAINT chk_bookings_flag CHECK (stock_reserved IN (0, 1)),
  CONSTRAINT chk_bookings_must_reserve CHECK (status NOT IN ('held','approved') OR stock_reserved = 1),
  CONSTRAINT chk_bookings_must_release CHECK (status NOT IN ('rejected','expired','replaced') OR stock_reserved = 0),
  CONSTRAINT chk_bookings_pending_late CHECK (status <> 'pending' OR stock_reserved = 1
    OR (held_until IS NOT NULL AND submitted_at >= held_until)),
  CONSTRAINT chk_bookings_held CHECK (status NOT IN ('held','expired') OR held_until IS NOT NULL),
  CONSTRAINT chk_bookings_submitted CHECK (status NOT IN ('pending','approved','rejected') OR submitted_at IS NOT NULL),
  CONSTRAINT chk_bookings_reviewed CHECK (status NOT IN ('approved','rejected') OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)),
  CONSTRAINT chk_bookings_reason CHECK (status <> 'rejected' OR rejection_reason IS NOT NULL),
  CONSTRAINT chk_bookings_token CHECK (status <> 'approved' OR ticket_token IS NOT NULL),
  CONSTRAINT chk_bookings_refund CHECK (refund_status = 'none' OR status = 'rejected'),
  CONSTRAINT chk_bookings_refunded CHECK (refund_status <> 'refunded' OR (refunded_by IS NOT NULL AND refunded_at IS NOT NULL)),
  CONSTRAINT chk_bookings_checkin CHECK (checked_in_at IS NULL OR status = 'approved'),
  CONSTRAINT chk_bookings_checker CHECK ((checked_in_at IS NULL) = (checked_in_by IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Ticket lines of a booking (names and prices are snapshots)
CREATE TABLE booking_items (
  booking_id        INT UNSIGNED NOT NULL,
  ticket_type_id    INT UNSIGNED NOT NULL,
  ticket_type_name  VARCHAR(80) NOT NULL,
  unit_price_egp    INT UNSIGNED NOT NULL,
  quantity          TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (booking_id, ticket_type_id),
  KEY ix_booking_items_type (ticket_type_id),
  CONSTRAINT fk_items_booking FOREIGN KEY (booking_id) REFERENCES bookings (id),
  CONSTRAINT fk_items_type FOREIGN KEY (ticket_type_id) REFERENCES ticket_types (id),
  CONSTRAINT chk_items_quantity CHECK (quantity BETWEEN 1 AND 8)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Payment screenshots (the image itself is a file outside the web folder)
CREATE TABLE payment_proofs (
  booking_id     INT UNSIGNED NOT NULL,
  stored_name    VARCHAR(80) NOT NULL,
  original_name  VARCHAR(255) NOT NULL,
  mime_type      VARCHAR(30) NOT NULL,
  size_bytes     INT UNSIGNED NOT NULL,
  sha256         CHAR(64) NOT NULL,
  PRIMARY KEY (booking_id),
  UNIQUE KEY uq_proofs_stored (stored_name),
  KEY ix_proofs_sha256 (sha256),
  CONSTRAINT fk_proofs_booking FOREIGN KEY (booking_id) REFERENCES bookings (id),
  CONSTRAINT chk_proofs_mime CHECK (mime_type IN ('image/png','image/jpeg','image/webp')),
  CONSTRAINT chk_proofs_size CHECK (size_bytes BETWEEN 1 AND 5242880)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
