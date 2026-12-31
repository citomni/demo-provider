-- Apply once to an existing database whose demoprov_notices table predates this change, before the code
-- of this change is used: That code reads ended_at in every query. The code before it works with the
-- column too, but its queries can no longer use the index, and it ignores ended_at, so a process that
-- still runs it shows a notice that the new code has ended.
--
-- Nothing is required of the stored rows, and no value is changed or lost. Every stored notice gets
-- ended_at NULL, also one that was ended by hand: The code before this change wrote that moment to
-- ends_at, where nothing tells it from a scheduled end. Such a notice stays ended by its ends_at, as
-- until now, so one that was ended in the hour that repeats when daylight saving time ends can still
-- become current again in that hour.
--
-- To go back to the code before this change, keep the column and the index, and run this statement when
-- the new code no longer runs. Without it, a notice that the new code has ended is current or upcoming
-- again until its scheduled end. With it, the scheduled times of these notices are lost:
--   UPDATE demoprov_notices SET starts_at = LEAST(starts_at, ended_at), ends_at = ended_at WHERE ended_at IS NOT NULL
--
-- DDL implicitly commits. A fresh install imports sql/citomni_demo-provider.sql instead.
ALTER TABLE demoprov_notices
	ADD COLUMN ended_at datetime DEFAULT NULL AFTER ends_at,
	DROP KEY ix_demoprov_notices_window,
	ADD KEY ix_demoprov_notices_window (ended_at, ends_at, starts_at);
