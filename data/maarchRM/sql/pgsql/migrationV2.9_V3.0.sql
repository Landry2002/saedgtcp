-- Migration script for PGSQL from Maarch RM V2.9 to V3.0

-- add column for certificate in medona.message
ALTER TABLE "medona"."message" ADD COLUMN "certificateArchiveId" text;
ALTER TABLE "medona"."message" ADD COLUMN "originatorOrgRegNumbers" text NULL;

ALTER TABLE "recordsManagement"."descriptionField" ADD COLUMN "sensitiveData" boolean default false;

INSERT INTO "lifeCycle"."eventFormat" ("type","format","message","notification") VALUES ('recordsManagement/hashMigration', 'resId hashAlgorithm hash address convertedHashAlgorithm convertedHash', 'Migration cryptographique', false);
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/metadataModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address retentionStartDate retentionDuration finalDisposition previousStartDate previousDuration previousFinalDisposition originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/retentionRuleModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address accessRuleStartDate accessRuleDuration previousAccessRuleStartDate previousAccessRuleDuration originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges'  WHERE type = 'recordsManagement/accessRuleModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'archivalProfileReference dataChanges archivalProfileModifiedByAccountName'  WHERE type = 'recordsManagement/archivalProfileModification';

INSERT INTO "lifeCycle"."eventFormat" ("type","format","message","notification") VALUES
	('auth/addPrivilegeToRole', 'roleId roleName privilegeUserStory', 'Ajout d''un privilège à un rôle', false),
	('auth/removePrivilegeToRole', 'roleId roleName privilegeUserStory', 'Retrait d''un privilège à un rôle', false),
	('auth/userAddRole', 'userId accountName roleId roleName', 'Ajout d''un rôle à un utilisateur', false),
	('auth/userCreation', 'userId accountName dataChanges', 'Création d''un utilisateur', false),
	('auth/userDisabled', 'userId accountName', 'Désactivation d''un utilisateur', false),
	('auth/userEnabled', 'userId accountName', 'Activation d''un utilisateur', false),
	('auth/userLock', 'userId accountName', 'Verrouillage d''un utilisateur', false),
	('auth/userModification', 'userId accountName dataChanges', 'Modification d''un utilisateur', false),
	('auth/userPasswordModification', 'userId accountName previousHash currentHash', 'Modification du mot de passe d''un utilisateur', false),
	('auth/userRemoveRole', 'userId accountName roleId roleName', 'Retrait d''un rôle à un utilisateur', false),
	('auth/userUnlock', 'userId accountName', 'Déverrouillage d''un utilisateur', false),
	('organization/addUserPosition', 'userId accountName orgId orgName', 'Ajout d''un utilisateur dans une organisation',  false),
	('organization/removeUserPosition', 'userId accountName orgId orgName', 'Retrait d''un utilisateur d''une organisation', false),
	('recordsManagement/hashMigration', 'resId hashAlgorithm hash address convertedHashAlgorithm convertedHash', 'Migration cryptographique', false)
;
