-- Apply once, manually, to an existing database (back up first).
--
-- practice_locations.id was created without PRIMARY KEY / AUTO_INCREMENT.
-- On servers with a non-strict sql_mode every row added from the page got id = 0,
-- so the delete button could not identify a single row (the page skipped it, and
-- "DELETE ... WHERE id = 0" would have removed every manually added row at once).
--
-- This keeps every existing positive, unique id, gives rows with id 0/NULL or a
-- duplicated id a new unique id, then adds PRIMARY KEY + AUTO_INCREMENT.
-- No other table references practice_locations.id.
--
-- Safe to re-run by mistake: once applied, step 1 stops with
-- "ERROR 1075 ... there can be only one auto column" and nothing is changed.

-- 1) give every physical row a temporary unique handle so rows can be targeted one by one
ALTER TABLE `practice_locations`
    ADD COLUMN `tmp_row_no` INT NOT NULL AUTO_INCREMENT UNIQUE;

-- 2) keep the first row of each duplicated id, mark the others for renumbering
UPDATE `practice_locations` p
JOIN (
    SELECT `tmp_row_no`,
           ROW_NUMBER() OVER (PARTITION BY `id` ORDER BY `tmp_row_no`) AS rn
    FROM `practice_locations`
) d ON d.`tmp_row_no` = p.`tmp_row_no`
SET p.`id` = 0
WHERE d.rn > 1;

-- 3) renumber id 0/NULL rows after the current maximum id
SET @next_practice_location_id := (SELECT COALESCE(MAX(`id`), 0) FROM `practice_locations`);
UPDATE `practice_locations`
SET `id` = (@next_practice_location_id := @next_practice_location_id + 1)
WHERE `id` IS NULL OR `id` <= 0
ORDER BY `tmp_row_no`;

-- 4) drop the handle and make id a real auto-increment primary key
ALTER TABLE `practice_locations`
    DROP COLUMN `tmp_row_no`,
    MODIFY `id` INT NOT NULL AUTO_INCREMENT,
    ADD PRIMARY KEY (`id`);
