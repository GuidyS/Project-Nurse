-- Apply once to an existing database (back up first).
--
-- "จัดอาจารย์ผู้สอน" now records, per subject in the active curriculum:
--   instructor_hours  teaching hours of the course instructor (อาจารย์ประจำวิชา)
--   assistant_id      teaching assistant (อาจารย์ผู้ช่วยสอน), a faculty_id
--   assistant_hours   teaching hours of the assistant
-- These are shown on the teacher's profile and in the dean's "บุคลากรภายในคณะ".
--
-- The application also adds these columns automatically on first use
-- (teachingAssignmentsEnsureSchema). Run this file instead when the database
-- user on the server is not allowed to ALTER tables.
--
-- Running it again stops at the first statement with
-- "Duplicate column name 'instructor_hours'" and changes nothing.

ALTER TABLE `curriculum_subject_meta`
    ADD COLUMN `instructor_hours` DECIMAL(5,1) NULL DEFAULT NULL COMMENT 'ชั่วโมงสอนของอาจารย์ประจำวิชา' AFTER `instructor_id`,
    ADD COLUMN `assistant_id` VARCHAR(32) NULL DEFAULT NULL COMMENT 'อาจารย์ผู้ช่วยสอน (faculty_id)' AFTER `instructor_hours`,
    ADD COLUMN `assistant_hours` DECIMAL(5,1) NULL DEFAULT NULL COMMENT 'ชั่วโมงสอนของอาจารย์ผู้ช่วยสอน' AFTER `assistant_id`;
