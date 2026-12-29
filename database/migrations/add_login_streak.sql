-- ==========================================
-- Quizora Migration: Daily Login Streak
-- ==========================================
-- Check existing columns first:
--   SHOW COLUMNS FROM users;
--
-- Run these statements only if last_login_date
-- and login_streak do not already exist.

USE quizora_db;

ALTER TABLE users
    ADD COLUMN last_login_date DATE NULL DEFAULT NULL AFTER role,
    ADD COLUMN login_streak INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_login_date;
