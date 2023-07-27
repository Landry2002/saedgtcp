-- Insert new event hashMigration
INSERT INTO "lifeCycle"."eventFormat" ("type","format","message","notification") VALUES ('recordsManagement/hashMigration', 'resId hashAlgorithm hash address convertedHashAlgorithm convertedHash', 'Migration cryptographique', false);
INSERT INTO "batchProcessing"."scheduling" ("schedulingId","name","taskId","frequency","parameters","executedBy","lastExecution","nextExecution","status") VALUES ('hashMigration', 'Migration de Hash', '15', '00;08;;;;;;;', '50 3600', 'System', NULL, NULL, 'paused');
