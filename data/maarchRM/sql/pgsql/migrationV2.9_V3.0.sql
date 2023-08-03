-- Migration script for PGSQL from Maarch RM V2.9 to V3.0

UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/metadataModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address retentionStartDate retentionDuration finalDisposition previousStartDate previousDuration previousFinalDisposition originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/retentionRuleModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address accessRuleStartDate accessRuleDuration previousAccessRuleStartDate previousAccessRuleDuration originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges'  WHERE type = 'recordsManagement/accessRuleModification';
