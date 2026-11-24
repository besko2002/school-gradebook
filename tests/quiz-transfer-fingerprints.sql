-- Compare a release DB COPY before/after the additive transfer migration.
-- Only the newly added nullable fields are excluded; old values and snapshots must match.
SELECT 'users' AS table_name, count(*) AS rows, md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) AS fingerprint FROM users t
UNION ALL SELECT 'classes', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM classes t
UNION ALL SELECT 'enrollments', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM enrollments t
UNION ALL SELECT 'assessments', count(*), md5(coalesce(string_agg((to_jsonb(t) - 'source_quiz_id')::text, '' ORDER BY id), '')) FROM assessments t
UNION ALL SELECT 'grades', count(*), md5(coalesce(string_agg((to_jsonb(t) - 'imported_quiz_attempt_id' - 'quiz_imported_at' - 'quiz_imported_by' - 'manual_score_at')::text, '' ORDER BY id), '')) FROM grades t
UNION ALL SELECT 'quizzes', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM quizzes t
UNION ALL SELECT 'quiz_attempts', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM quiz_attempts t
UNION ALL SELECT 'quarter_publications', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM quarter_publications t
UNION ALL SELECT 'semester_publications', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM semester_publications t
ORDER BY table_name;
