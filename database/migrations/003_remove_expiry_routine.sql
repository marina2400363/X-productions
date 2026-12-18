-- Hold expiry moved into PHP (TicketStock::releaseExpired), so the database no
-- longer needs the procedure or the event that did it. A new database never has
-- them; this removes them from one built earlier. No table or row is touched.
-- Dropping the procedure also removes the website account's right to run it.

DROP EVENT IF EXISTS `{{DB}}`.ev_release_expired_holds;

DROP PROCEDURE IF EXISTS `{{DB}}`.sp_release_expired_holds;
