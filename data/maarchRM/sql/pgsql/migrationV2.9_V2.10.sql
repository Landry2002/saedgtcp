-- Migration script for PGSQL from Maarch RM V2.9 to V2.10

-- add column for certificate in medona.message
ALTER TABLE "medona"."message" ADD COLUMN "certificateArchiveIdentifier" text;
