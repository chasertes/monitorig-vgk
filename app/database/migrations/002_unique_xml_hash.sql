-- Migration: 002_unique_xml_hash
-- Description: Enforce unique SHA-256 hashes for event XML documents.

-- Remove the previous non-unique index.
DROP INDEX IF EXISTS idx_events_xml_hash;

-- A non-null XML hash must identify exactly one event.
-- Multiple NULL values remain allowed for compatibility with old records.
CREATE UNIQUE INDEX IF NOT EXISTS idx_events_xml_hash_unique
    ON events (xml_hash)
    WHERE xml_hash IS NOT NULL;
