-- Run before/after upgrading a COPY of Phase 2. Ignores only the newly added nullable FK.
SELECT 'users' AS table_name, count(*) AS rows,
    md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) AS fingerprint FROM users t
UNION ALL SELECT 'classes', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM classes t
UNION ALL SELECT 'enrollments', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM enrollments t
UNION ALL SELECT 'assessments', count(*), md5(coalesce(string_agg((to_jsonb(t) - 'quarter_gradebook_id')::text, '' ORDER BY id), '')) FROM assessments t
UNION ALL SELECT 'grades', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM grades t
UNION ALL SELECT 'lessons', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM lessons t
UNION ALL SELECT 'lesson_completions', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM lesson_completions t
UNION ALL SELECT 'quizzes', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM quizzes t
UNION ALL SELECT 'quiz_attempts', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM quiz_attempts t
ORDER BY table_name;
