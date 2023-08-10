-- Migration script for PGSQL from Maarch RM V2.9 to V3.0

UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/metadataModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address retentionStartDate retentionDuration finalDisposition previousStartDate previousDuration previousFinalDisposition originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges' WHERE type = 'recordsManagement/retentionRuleModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'resId hashAlgorithm hash address accessRuleStartDate accessRuleDuration previousAccessRuleStartDate previousAccessRuleDuration originatorOrgRegNumber archiverOrgRegNumber originatorArchiveId dataChanges'  WHERE type = 'recordsManagement/accessRuleModification';
UPDATE "lifeCycle"."eventFormat" SET format = 'archivalProfileReference dataChanges archivalProfileModifiedByAccountName'  WHERE type = 'recordsManagement/archivalProfileModification';

INSERT INTO "lifeCycle"."eventFormat" ("type","format","message","notification") VALUES
	('auth/addPrivilegeToRole', 'roleId roleName privilegeUserStory privilegeAddedByAccountName', 'Ajout d''un privilège à un rôle', false),
	('auth/removePrivilegeToRole', 'roleId roleName privilegeUserStory privilegeRemovedByAccountName', 'Retrait d''un privilège à un rôle', false),
	('auth/userAddRole', 'userId accountName roleId roleName roleAddedByAccountName', 'Ajout d''un rôle à un utilisateur', false),
	('auth/userCreation', 'userId accountName createdByAccountName dataChanges', 'Création d''un utilisateur', false),
	('auth/userDisabled', 'userId accountName disabledByAccountName', 'Désactivation d''un utilisateur', false),
	('auth/userEnabled', 'userId accountName enabledByAccountName', 'Activation d''un utilisateur', false),
	('auth/userLock', 'userId accountName lockByAccountName', 'Verrouillage d''un utilisateur', false),
	('auth/userModification', 'userId accountName modifiedByAccountName dataChanges', 'Modification d''un utilisateur', false),
	('auth/userPasswordModification', 'userId accountName previousHash currentHash', 'Modification du mot de passe d''un utilisateur', false),
	('auth/userRemoveRole', 'userId accountName roleId roleName roleRemovedByAccountName', 'Retrait d''un rôle à un utilisateur', false),
	('auth/userUnlock', 'userId accountName unlockByAccountName', 'Déverrouillage d''un utilisateur', false),
	('organization/addUserPosition', 'userId accountName orgId orgName userPositionAddedByAccountName', 'Ajout d''un utilisateur dans une organisation',  false),
	('organization/removeUserPosition', 'userId accountName orgId orgName userPositionRemovedByAccountName', 'Retrait d''un utilisateur d''une organisation', false)
;
