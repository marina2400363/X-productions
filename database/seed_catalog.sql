-- X-Productions: catalogue seed (categories, events, schedules, ticket types)
-- Generated from the Phase 1 sample data in js/data.js.
-- Change from Phase 1: 2026 event dates are moved to 2027 (same day and month).
-- Run after schema.sql on an empty database. All or nothing.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION';
SET SESSION time_zone = '+00:00';

START TRANSACTION;

INSERT INTO categories (slug, name, label, sort_order) VALUES
  ('concert', 'Concerts', 'Concert', 1),
  ('festival', 'Festivals', 'Festival', 2),
  ('prom', 'Proms', 'Prom', 3),
  ('show', 'Comedy & Shows', 'Show', 4),
  ('family', 'Family', 'Family', 5),
  ('expo', 'Expos', 'Expo', 6);

-- nile-nights-live
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('nile-nights-live', (SELECT id FROM categories WHERE slug = 'concert'), NULL, 'Nile Nights Live', 'Layla Vox & the Cairo Strings', 'Cairo', 'Grand Arena, New Cairo', 'New Cairo · about 25 minutes from Downtown.', 'Doors 7:00 PM · Show 8:00 PM', '2027-10-30', '20:00:00', 'Layla Vox and the Cairo Strings bring a full-length live concert to the Grand Arena — favourite songs, new orchestral arrangements and a 24-piece string section, with clear sightlines from every section.

Entry is by QR ticket from My Tickets. Ages 12 and up; younger guests must be accompanied by an adult.', 'photo-1493225457124-a3eb161ffa5f', 'on-sale', 1);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '7:00 PM', 'Doors open'),
  (@event_id, 2, '8:00 PM', 'Opening set — Noor Atlas Trio'),
  (@event_id, 3, '8:55 PM', 'Layla Vox & the Cairo Strings'),
  (@event_id, 4, '10:45 PM', 'Finale & close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'standard', 'Standard', 'Reserved seating', 650, 412, 412, 1),
  (@event_id, 'premium', 'Premium', 'Closer view · fast-lane entry', 1200, 112, 112, 2),
  (@event_id, 'front-row', 'Front Row', 'First three rows', 2500, 18, 18, 3);

-- golden-gala-prom-2026
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('golden-gala-prom-2026', (SELECT id FROM categories WHERE slug = 'prom'), NULL, 'Golden Gala Prom 2026', 'Senior class prom night', 'Cairo', 'Nile Ballroom, Zamalek', 'Zamalek · on the Nile, about 10 minutes from Downtown.', 'Arrival 7:00 PM · Dinner 8:00 PM', '2027-11-07', '19:00:00', 'A black-tie evening for graduating classes: a plated dinner, a live band, a DJ set and the crowning ceremony, in a ballroom overlooking the Nile.

Formal dress code. Guests must be 16 or over and bring a valid school ID; tables are assigned when you book.', 'photo-1492684223066-81342ee5ff30', 'on-sale', 2);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '7:00 PM', 'Arrival & photo wall'),
  (@event_id, 2, '8:00 PM', 'Dinner is served'),
  (@event_id, 3, '9:30 PM', 'Live band & dance floor'),
  (@event_id, 4, '11:00 PM', 'Prom king and queen'),
  (@event_id, 5, '12:00 AM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'general', 'General', 'Open seating', 1100, 260, 260, 1),
  (@event_id, 'premium-table', 'Premium Table', 'Front tables · welcome drink', 1600, 90, 90, 2),
  (@event_id, 'vip-table', 'VIP Table', 'Stage-side tables · priority entry', 2400, 16, 16, 3);

-- sahel-sounds-festival
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('sahel-sounds-festival', (SELECT id FROM categories WHERE slug = 'festival'), NULL, 'Sahel Sounds Festival', '3 stages · 14 artists', 'North Coast', 'Blue Lagoon, North Coast', 'North Coast · about 2 hours from Cairo by car.', 'Gates 3:00 PM · Music from 4:00 PM', '2027-11-13', '16:00:00', 'A full day of live music by the water: fourteen artists across three stages, with sunset sets on the main stage and food and drink along the lagoon.

Open-air event for ages 16 and up. Bring a valid ID; outside drinks are not allowed.', 'photo-1533174072545-7a4b6ad7a6c3', 'on-sale', 3);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '3:00 PM', 'Gates open'),
  (@event_id, 2, '4:00 PM', 'Lagoon Stage opens'),
  (@event_id, 3, '6:30 PM', 'Sunset sets on the Main Stage'),
  (@event_id, 4, '9:00 PM', 'Headline set'),
  (@event_id, 5, '11:30 PM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'general', 'General', 'General admission', 900, 1240, 1240, 1),
  (@event_id, 'premium', 'Premium', 'Shaded viewing deck', 1600, 320, 320, 2),
  (@event_id, 'vip-lounge', 'VIP Lounge', 'Lounge access · private bar', 3200, 24, 24, 3);

-- laugh-out-cairo
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('laugh-out-cairo', (SELECT id FROM categories WHERE slug = 'show'), 'Comedy', 'Laugh Out Cairo', 'Stand-up comedy night', 'Cairo', 'Downtown Theatre, Cairo', 'Downtown Cairo · a short walk from Tahrir Square.', 'Doors 8:00 PM · Show 9:00 PM', '2027-11-21', '21:00:00', 'An evening of stand-up from six of Cairo''s sharpest comedians, in an intimate theatre where every seat is close to the stage.

Sets are in Arabic and English. Ages 16 and up.', 'photo-1516450360452-9312f5e86fc7', 'on-sale', NULL);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '8:00 PM', 'Doors open'),
  (@event_id, 2, '9:00 PM', 'Opening act'),
  (@event_id, 3, '9:30 PM', 'Headline comedians'),
  (@event_id, 4, '10:45 PM', 'Closing set');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'standard', 'Standard', 'Reserved seating', 450, 186, 186, 1),
  (@event_id, 'front-rows', 'Front Rows', 'First four rows', 750, 22, 22, 2);

-- cirque-lumiere
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('cirque-lumiere', (SELECT id FROM categories WHERE slug = 'show'), NULL, 'Cirque Lumière', 'Acrobatic family show', 'Cairo', 'Grand Arena, New Cairo', 'New Cairo · about 25 minutes from Downtown.', 'Doors 5:00 PM · Show 6:00 PM', '2027-11-28', '18:00:00', 'A two-hour acrobatic production of aerial silks, hand-balancing and light-and-shadow choreography, performed in the round so every seat has a close view.

Suitable for all ages. Every guest who needs a seat needs a ticket.', 'photo-1524368535928-5b5e00ddc76b', 'on-sale', NULL);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '5:00 PM', 'Doors open'),
  (@event_id, 2, '6:00 PM', 'Show, part one'),
  (@event_id, 3, '7:00 PM', 'Interval'),
  (@event_id, 4, '7:20 PM', 'Show, part two'),
  (@event_id, 5, '8:15 PM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'standard', 'Standard', 'Reserved seating', 800, 540, 540, 1),
  (@event_id, 'premium', 'Premium', 'Closer view', 1300, 190, 190, 2),
  (@event_id, 'ringside', 'Ringside', 'Front ring, closest to the stage', 2000, 30, 30, 3);

-- winter-food-music-fair
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('winter-food-music-fair', (SELECT id FROM categories WHERE slug = 'festival'), NULL, 'Winter Food & Music Fair', '60+ vendors · live bands', 'Cairo', 'Nile Pavilion, Maadi', 'Maadi · along the Corniche, about 20 minutes from Downtown.', 'Open 4:00 PM · Close 11:00 PM', '2027-12-04', '16:00:00', 'More than sixty food and drink vendors, a seasonal market and live bands across two stages at the Nile Pavilion, with heated seating areas.

A ticket covers entry only; food and drinks are paid for at each stall. All ages welcome.', 'photo-1506157786151-b8491531f063', 'on-sale', NULL);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '4:00 PM', 'Gates open'),
  (@event_id, 2, '5:00 PM', 'Live band, Garden Stage'),
  (@event_id, 3, '7:30 PM', 'Main Stage set'),
  (@event_id, 4, '9:30 PM', 'Closing act'),
  (@event_id, 5, '11:00 PM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'entry', 'Entry', 'General admission', 200, 2000, 2000, 1),
  (@event_id, 'fast-lane', 'Fast Lane', 'Skip the queue · welcome drink', 350, 600, 600, 2);

-- little-wonders-magic-day
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('little-wonders-magic-day', (SELECT id FROM categories WHERE slug = 'family'), NULL, 'Little Wonders Magic Day', 'Kids magic & games', 'Cairo', 'Heliopolis Club Hall', 'Heliopolis · near Korba, with on-site parking.', 'Doors 10:30 AM · Show 11:00 AM', '2027-12-12', '11:00:00', 'A morning of close-up magic, puppet shows and games for children aged 3 to 10, run by a team of family entertainers. Parents are welcome to stay.

Every guest needs a ticket. Recommended for ages 3 to 10.', NULL, 'on-sale', NULL);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '10:30 AM', 'Doors open'),
  (@event_id, 2, '11:00 AM', 'Magic show'),
  (@event_id, 3, '12:00 PM', 'Games & face painting'),
  (@event_id, 4, '1:00 PM', 'Puppet theatre'),
  (@event_id, 5, '2:00 PM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'standard', 'Standard', 'Reserved seating', 350, 140, 140, 1),
  (@event_id, 'front-seats', 'Front Seats', 'Front rows · photo with the magician', 550, 20, 20, 2);

-- new-years-eve-live
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('new-years-eve-live', (SELECT id FROM categories WHERE slug = 'concert'), NULL, 'New Year''s Eve Live', 'Layla Vox · Noor Atlas · Helix', 'Cairo', 'Grand Arena, New Cairo', 'New Cairo · about 25 minutes from Downtown.', 'Doors 8:00 PM · Show 9:00 PM', '2027-12-31', '21:00:00', 'See the year out with three headline acts, a full countdown and fireworks over the Grand Arena.

Ages 18 and up. Entry is by QR ticket and doors close at 11:30 PM.', 'photo-1514525253161-7a46d19cd819', 'on-sale', NULL);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '8:00 PM', 'Doors open'),
  (@event_id, 2, '9:00 PM', 'Helix'),
  (@event_id, 3, '10:15 PM', 'Noor Atlas'),
  (@event_id, 4, '11:30 PM', 'Layla Vox'),
  (@event_id, 5, '12:00 AM', 'Countdown & fireworks'),
  (@event_id, 6, '1:00 AM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'general', 'General', 'Standing', 1800, 900, 900, 1),
  (@event_id, 'premium', 'Premium', 'Reserved seating', 3200, 220, 220, 2),
  (@event_id, 'vip', 'VIP', 'Front section · private bar', 5500, 40, 40, 3);

-- creator-gaming-expo
INSERT INTO events (slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info, event_date, start_time, description, image, status, featured_position)
VALUES ('creator-gaming-expo', (SELECT id FROM categories WHERE slug = 'expo'), NULL, 'Creator & Gaming Expo', 'Two-day expo', 'Cairo', 'Cairo Convention Hall, Nasr City', 'Nasr City · with on-site parking.', 'Opens 10:00 AM · Closes 8:00 PM', '2027-01-15', '10:00:00', 'Two days of creator meet-ups, game demos, tournaments and workshops across three halls. Try upcoming titles and watch the live finals.

All ages. A day pass is valid for the date printed on your ticket.', NULL, 'on-sale', NULL);
SET @event_id = LAST_INSERT_ID();
INSERT INTO event_program_items (event_id, position, time_label, title) VALUES
  (@event_id, 1, '10:00 AM', 'Doors open'),
  (@event_id, 2, '11:00 AM', 'Creator talks'),
  (@event_id, 3, '1:00 PM', 'Tournament qualifiers'),
  (@event_id, 4, '4:00 PM', 'Workshops'),
  (@event_id, 5, '6:00 PM', 'Live finals'),
  (@event_id, 6, '8:00 PM', 'Close');
INSERT INTO ticket_types (event_id, code, name, note, price_egp, quantity_total, quantity_available, position) VALUES
  (@event_id, 'day-pass', 'Day Pass', 'One day', 250, 1500, 1500, 1),
  (@event_id, 'two-day-pass', 'Two-Day Pass', 'Both days', 400, 800, 800, 2),
  (@event_id, 'vip-pass', 'VIP Pass', 'Fast entry · creator meet-ups', 900, 60, 60, 3);

COMMIT;
