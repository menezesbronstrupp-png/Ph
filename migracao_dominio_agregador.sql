-- Atualiza uma instalação existente do Modelo 1 para o novo agregador.
-- Não altera agent_code, agent_secret, agent_token, saldo ou qualquer callback do cassino.

START TRANSACTION;

UPDATE `igamewin`
SET `url` = 'https://painel.dtxapi.site/api/v1'
WHERE `id` = 1;

COMMIT;
