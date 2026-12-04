
-- Ajout du kilométrage de référence et du jour de traitement

ALTER TABLE `zl_ordres_transport`
    ADD COLUMN `km_reference` INT(11) NULL,
    ADD COLUMN `jour_traitement` ENUM(
        'lundi',
        'mardi',
        'mercredi',
        'jeudi',
        'vendredi'
    ) NULL;
