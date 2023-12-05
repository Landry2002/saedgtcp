-- Migration script for PGSQL from Maarch RM V2.9 to V2.10

-- Insert new event hashMigration
INSERT INTO "lifeCycle"."eventFormat" ("type","format","message","notification") VALUES ('recordsManagement/hashMigration', 'resId hashAlgorithm hash address convertedHashAlgorithm convertedHash', 'Migration cryptographique', false);

-- add column for certificate in medona.message
ALTER TABLE "medona"."message" ADD COLUMN "certificateArchiveId" text;

ALTER TABLE "recordsManagement"."descriptionField" ADD COLUMN "sensitiveData" boolean default false;
