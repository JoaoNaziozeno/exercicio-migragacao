<?php

require_once __DIR__ . '/functions.php';
$CFG = require __DIR__ . '/config.php'; /*Chama o arquivo de conexão com o banco de dados, no caso o $CFG será um objeto com as configurações, o return*/

try {
    log_msg("Iniciando migração");

    $origem = connect_db($CFG->origem); /*Chama a função connect_db do functions.php passando as configurações de origem do banco de dados da mesma forma o $destino chama para o banco de destino*/
    $destino = connect_db($CFG->destino);

    criar_estruturas_destino($destino); /*Chama a função criar_estruturas_destino do functions.php para garantir que as tabelas de destino existam*/
    log_msg("Estruturas destino validadas/criadas.");

    $mapa = carregar_mapeamento_em_memoria($destino); /*Carrega o mapeamento existente entre IDs de origem e destino para evitar DUPLICAÇÕES*/
    log_msg("Mapa carregado. " . count($mapa) . " itens pré-existentes.");

    $stmtSelecionaPessoas = $origem->prepare("SELECT id, nome, cpf_cnpj, data_nascimento, created_at, updated_at FROM pessoa"); /*Prepara a consulta para selecionar todas as pessoas da tabela de origem*/
    $stmtSelecionaPessoas->execute();                                                                                           /*Executa a consulta preparada*/
    $res = $stmtSelecionaPessoas->get_result();                                                                                 /*Obtém o resultado da consulta*/

    $inserePessoa = $destino->prepare("INSERT INTO pessoa_destino (externo_id, nome, cpf_cnpj, data_nascimento, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)");   /*Prepara a instrução para inserir pessoas na tabela de destino*/
    if (!$inserePessoa) throw new Exception("Prepare inserePessoa falhou: " . $destino->error); 

    $total = 0;
    $inseridos = 0;
    $ignorados = 0;
    while ($row = $res->fetch_assoc()) {    /*Itera sobre cada linha do resultado da consulta*/
        $total++;                           /*Incrementa o contador total de pessoas processadas*/
        $id_origem = (int)$row['id'];       /*Converte o ID da pessoa de origem para inteiro*/
        if (isset($mapa[$id_origem])) {     /*Verifica se essa pessoa já foi migrada (se já existe no mapa)*/
            continue;                       /*Se já foi migrada, pula para a próxima iteração*/
        }

        $nome = $row['nome'];                                    /*Obtém o nome da pessoa*/
        $cpf_raw = $row['cpf_cnpj'];                             /*Obtém o CPF/CNPJ bruto da pessoa*/
        $data_nasc = $row['data_nascimento'];                    /*Obtém a data de nascimento da pessoa*/
        $created_at = $row['created_at'] ?? date('Y-m-d H:i:s'); /*Obtém a data de criação ou usa a data atual*/
        $updated_at = $row['updated_at'] ?? date('Y-m-d H:i:s'); /*Obtém a data de atualização ou usa a data atual*/
        $cpf_formatado = formatar_cpf_cnpj($cpf_raw);            /*Formata o CPF/CNPJ usando a função formatar_cpf_cnpj do functions.php*/
        if ($cpf_formatado === false) {                          /*Se o CPF/CNPJ for inválido, incrementa o contador de ignorados e registra uma mensagem no log*/
            $ignorados++;
            log_msg("PESSOA IGNORADA id_origem={$id_origem} nome=\"{$nome}\" cpf_raw=\"{$cpf_raw}\" (cpf/cnpj inválido)");
            continue;
        }

        if (!$inserePessoa->bind_param('isssss', $id_origem, $nome, $cpf_formatado, $data_nasc, $created_at, $updated_at)) { /*Vincula os parâmetros para a instrução de inserção no caso inteiros e strings*/
            $ignorados++;
            log_msg("Bind falhou para pessoa id_origem={$id_origem}: " . $inserePessoa->error);
            continue;
        }

        if (!$inserePessoa->execute()) { /*somente aqui executa a instrução de inserção*/
            log_msg("Insert pessoa falhou id_origem={$id_origem}: " . $inserePessoa->error);
            continue;
        }

        $id_destino = $inserePessoa->insert_id;                 /*Obtém o ID gerado para a pessoa inserida na tabela de destino para uso no mapeamento*/
        $inseridos++;

        gravar_mapeamento($destino, $id_origem, $id_destino);
        $mapa[$id_origem] = $id_destino;                        /*Atualiza o mapa com o novo mapeamento de IDs*/

        if ($total % 10 === 0) {                                /*A cada 10 registros processados, registra uma mensagem de progresso no log*/
            log_msg("Progresso pessoas: total={$total}, inseridos={$inseridos}, ignorados={$ignorados}");
        }
    }
    $inserePessoa->close(); /*Fecha a instrução preparada para pessoas*/
    $stmtSelecionaPessoas->close(); /*Fecha a instrução preparada para seleção de pessoas*/
    log_msg("Migração pessoas concluída. total={$total}, inseridos={$inseridos}, ignorados={$ignorados}");

    /*Essa parte migra emails utilizando o mapeamento $mapa)*/

    $total=0; $inseridos=0; $ignorados=0;
    $stmtSelEmails = $origem->prepare("SELECT id, email, id_pessoa, created_at, updated_at FROM pessoa_email");
    $stmtSelEmails->execute();
    $resE = $stmtSelEmails->get_result();

    $insEmail = $destino->prepare("INSERT INTO pessoa_email_destino (externo_id, email, id_pessoa, created_at, updated_at) VALUES (?, ?, ?, ?, ?)");
    if (!$insEmail) throw new Exception("Prepare insEmail falhou: " . $destino->error);

    while ($r = $resE->fetch_assoc()) {
        $total++;
        $id_origem_email = (int)$r['id'];
        $email_raw = $r['email'];
        $id_pessoa_origem = (int)$r['id_pessoa'];
        $created_at = $r['created_at'] ?? date('Y-m-d H:i:s');
        $updated_at = $r['updated_at'] ?? date('Y-m-d H:i:s');

        if (!validar_email($email_raw)) {
            $ignorados++;
            log_msg("EMAIL IGNORADO id_email={$id_origem_email} email=\"{$email_raw}\" -> inválido");
            continue;
        }

        if (!isset($mapa[$id_pessoa_origem])) {
            $ignorados++;
            log_msg("EMAIL IGNORADO id_email={$id_origem_email} -> pessoa origem id={$id_pessoa_origem} não migrada");
            continue;
        }

        $id_pessoa_destino = $mapa[$id_pessoa_origem];
        if (!$insEmail->bind_param('isiss', $id_origem_email, $email_raw, $id_pessoa_destino, $created_at, $updated_at)) {
            $ignorados++;
            log_msg("Bind insEmail falhou id_email={$id_origem_email}: " . $insEmail->error);
            continue;
        }
        if (!$insEmail->execute()) {
            log_msg("Insert email falhou id_email={$id_origem_email}: " . $insEmail->error);
            continue;
        }
        $inseridos++;
    }
    $insEmail->close();
    $stmtSelEmails->close();
    log_msg("Migração emails concluída. total={$total}, inseridos={$inseridos}, ignorados={$ignorados}");

    /* Essa parte migra telefones utilizando o mapeamento $mapa */

    $total=0; $inseridos=0; $ignorados=0;
    $stmtSelTel = $origem->prepare("SELECT id, telefone, id_pessoa, created_at, updated_at FROM pessoa_telefone");
    $stmtSelTel->execute();
    $resT = $stmtSelTel->get_result();

    $insTel = $destino->prepare("INSERT INTO pessoa_telefone_destino (externo_id, telefone, id_pessoa, created_at, updated_at) VALUES (?, ?, ?, ?, ?)");
    if (!$insTel) throw new Exception("Prepare insTel falhou: " . $destino->error);

    while ($r = $resT->fetch_assoc()) {
        $total++;
        $id_origem_tel = (int)$r['id'];
        $tel_raw = $r['telefone'];
        $id_pessoa_origem = (int)$r['id_pessoa'];
        $created_at = $r['created_at'] ?? date('Y-m-d H:i:s');
        $updated_at = $r['updated_at'] ?? date('Y-m-d H:i:s');

        $tel_fmt = formatar_telefone_padrao($tel_raw);
        if ($tel_fmt === false) {
            $ignorados++;
            log_msg("TELEFONE IGNORADO id_telefone={$id_origem_tel} raw=\"{$tel_raw}\" -> inválido ou sem DDD");
            continue;
        }

        if (!isset($mapa[$id_pessoa_origem])) {
            $ignorados++;
            log_msg("TELEFONE IGNORADO id_telefone={$id_origem_tel} -> pessoa origem id={$id_pessoa_origem} não migrada");
            continue;
        }

        $id_pessoa_destino = $mapa[$id_pessoa_origem];
        if (!$insTel->bind_param('isiss', $id_origem_tel, $tel_fmt, $id_pessoa_destino, $created_at, $updated_at)) {
            $ignorados++;
            log_msg("Bind insTel falhou id_telefone={$id_origem_tel}: " . $insTel->error);
            continue;
        }
        if (!$insTel->execute()) {
            log_msg("Insert tel falhou id_telefone={$id_origem_tel}: " . $insTel->error);
            continue;
        }
        $inseridos++;
    }
    $insTel->close();
    $stmtSelTel->close();
    log_msg("Migração telefones concluída. total={$total}, inseridos={$inseridos}, ignorados={$ignorados}");

    /* Essa parte migra endereços utilizando o mapeamento $mapa */

    $total=0; $inseridos=0; $ignorados=0;
    $stmtSelEnd = $origem->prepare("SELECT id, descricao, logradouro, numero, complemento, bairro, cep, cidade, estado, id_pessoa, created_at, updated_at FROM pessoa_endereco");
    $stmtSelEnd->execute();
    $resEnd = $stmtSelEnd->get_result();

    $insEnd = $destino->prepare("INSERT INTO pessoa_endereco_destino (externo_id, descricao, logradouro, numero, complemento, bairro, cep, cidade, estado, id_pessoa, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$insEnd) throw new Exception("Prepare insEnd falhou: " . $destino->error);

    while ($r = $resEnd->fetch_assoc()) {
        $total++;
        $id_origem_end = (int)$r['id'];
        $cep_raw = $r['cep'];
        $id_pessoa_origem = (int)$r['id_pessoa'];
        $created_at = $r['created_at'] ?? date('Y-m-d H:i:s');
        $updated_at = $r['updated_at'] ?? date('Y-m-d H:i:s');

        $cep_fmt = formatar_cep($cep_raw);
        if ($cep_fmt === false) {
            $ignorados++;
            log_msg("ENDERECO IGNORADO id_endereco={$id_origem_end} cep_raw=\"{$cep_raw}\" -> inválido");
            continue;
        }

        if (!isset($mapa[$id_pessoa_origem])) {
            $ignorados++;
            log_msg("ENDERECO IGNORADO id_endereco={$id_origem_end} -> pessoa origem id={$id_pessoa_origem} não migrada");
            continue;
        }

        $id_pessoa_destino = $mapa[$id_pessoa_origem];

        $descricao = $r['descricao'];
        $logradouro = $r['logradouro'];
        $numero = $r['numero'];
        $complemento = $r['complemento'];
        $bairro = $r['bairro'];
        $cidade = $r['cidade'];
        $estado = $r['estado'];

        if (!$insEnd->bind_param('issssssssiss', $id_origem_end, $descricao, $logradouro, $numero, $complemento, $bairro, $cep_fmt, $cidade, $estado, $id_pessoa_destino, $created_at, $updated_at)) {
            $ignorados++;
            log_msg("Bind insEnd falhou id_endereco={$id_origem_end}: " . $insEnd->error);
            continue;
        }
        if (!$insEnd->execute()) {
            log_msg("Insert endereco falhou id_endereco={$id_origem_end}: " . $insEnd->error);
            continue;
        }
        $inseridos++;
    }
    $insEnd->close();
    $stmtSelEnd->close();
    log_msg("Migração endereços concluída. total={$total}, inseridos={$inseridos}, ignorados={$ignorados}");

    $origem->close();
    $destino->close();

    log_msg("=== Migração finalizada com sucesso ===");
    echo "Migração concluída. Verifique o log: {$CFG->log_file}\n";

} catch (Exception $e) {
    log_msg("ERRO FATAL: " . $e->getMessage());
    echo "Erro fatal: " . $e->getMessage() . "\n";
    exit(1);
}

?>