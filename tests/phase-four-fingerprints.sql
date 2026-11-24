-- Preserve the Phase 3 baseline, including its immutable publication records.
\ir phase-three-fingerprints.sql
SELECT 'quarter_gradebooks' AS table_name, count(*) AS rows,
    md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) AS fingerprint FROM quarter_gradebooks t
UNION ALL SELECT 'quarter_publications', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM quarter_publications t
UNION ALL SELECT 'semester_publications', count(*), md5(coalesce(string_agg(to_jsonb(t)::text, '' ORDER BY id), '')) FROM semester_publications t
ORDER BY table_name;
