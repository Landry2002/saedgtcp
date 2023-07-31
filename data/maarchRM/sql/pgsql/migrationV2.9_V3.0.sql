-- Migration script for PGSQL from Maarch RM V2.9 to V3.0

UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/metadataModification';
