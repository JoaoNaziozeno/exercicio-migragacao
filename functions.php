<?php

$CFG = require __DIR__ . '/config.php'; /*Chama o arqui de conexão com o bancao de dados*/
date_default_timezone_set($CFG->timezone); /*chama a funçao de timezone no arquivo config.php para definir o fuso horário*/


function log_msg($msg) {
    global $CFG;
    $time = date('Y-m-d H:i:s');
    file_put_contents($CFG->log_file, "[$time] $msg\n", FILE_APPEND); /*Esta linha grava a mensagem que está dentro da variavel $msg no arquivo de log especificado em migrar.php*/
}


function connect_db($cfg) {
    $mysqli = new mysqli($cfg->host, $cfg->user, $cfg->pass, $cfg->db); /*Esta função cria a conexao com o banco de dados usando as informaçoes do arquivo config.php*/
    if ($mysqli->connect_errno) {
        throw new Exception("Erro conexão MySQL ({$cfg->host}): " . $mysqli->connect_error); /*Se houver algum erro na conexao, ele lança uma exceção com a mensagem de erro*/
    }
    return $mysqli;
}


function limpar_digitos($s) {
    return preg_replace('/\D+/', '', (string)$s); /*Esta função remove todos os caracteres que não são dígitos de uma string, \D+ transforma em '' (nada) retornando apenas os números*/
}

function formatar_cpf_cnpj($raw) { 
    $d = limpar_digitos($raw); /*Esta linha chama a função limpar_digitos para remover todos os caracteres que não são dígitos da string $raw*/
    if (strlen($d) === 11) {
        return  substr($d,0,3) . '.' .
                substr($d,3,3) . '.' . 
                substr($d,6,3) . '-' . 
                substr($d,9,2); /*Esta linha formata o CPF no padrão 000.000.000-00 lembrando que $d é a string apenas com números e os digitos 3,3 por exemplo seria os três primeiros números, os três seguintes e assim por diante*/
    } elseif (strlen($d) === 14) {
        return  substr($d,0,2) . '.' . 
                substr($d,2,3) . '.' . 
                substr($d,5,3) . '/' . 
                substr($d,8,4) . '-' . 
                substr($d,12,2); /*A mesma coisa de cima porem com quantidade diferente de dígitos para CNPJ*/
    } else {
        return false;
    }
}

function validar_email($email) {
    $email = trim($email); /*Esta linha remove espaços em branco no início e no fim da string de email - FUNÇÃO DO PHP*/
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; /*Esta linha usa a função filter_var para validar o formato do email. Se o email for válido, retorna true; caso contrário, retorna false. FUNÇÃO DO PHP COM FILTRO*/
}

function formatar_telefone_padrao($raw) {
    $d = limpar_digitos($raw);

    if (substr($d,0,4)==='0055') {
        $d = substr($d,4);              /*remove o código do país 0055 se existir no início do número (possíveis numeros internacionais)*/
    } elseif (substr($d,0,2)==='55') {
        $d = substr($d,2);              /*remove o código do país 55 se existir no início do número*/
    }

    $len = strlen($d);             /* conta o tamanho da string de dígitos */

    if ($len === 11) {              /*se for 11 dígitos, considera 2 digitos para o DDD + os 9 número do telefone*/
        $ddd = substr($d,0,2);
        $num = substr($d,2); 
    } elseif ($len === 10) {        /*se for 10 dígitos, considera 2 digitos para o DDD + os 8 número do telefone e adiciona o 9 após o DDD*/
        $ddd = substr($d,0,2);
        $num8 = substr($d,2);
        $num = '9' . $num8;         /* insere o 9 logo após o DDD */
    } else {
        return false; /* inválido (sem DDD ou formato inesperado) */
    }

    // agora $num tem 9 dígitos
    if (strlen($num) !== 9) return false;
    return sprintf('(%s)%s-%s', $ddd, substr($num,0,5), substr($num,5,4)); /*Formata adicionando os () e o -*/
}

function formatar_cep($raw) {
    $d = limpar_digitos($raw);
    if (strlen($d) !== 8) return false;             /* verifica se tem 8 digitos */
    return substr($d,0,5) . '-' . substr($d,5,3);   /*Formata o CEP no padrão 00000-000*/
}

function criar_estruturas_destino($destino) {
    $queries = [];

    $queries[] = <<<SQL
CREATE TABLE IF NOT EXISTS pessoa_destino (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  externo_id INT UNSIGNED DEFAULT NULL,
  nome VARCHAR(150) NOT NULL,
  cpf_cnpj VARCHAR(20) NOT NULL,
  data_nascimento DATE NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_externo_id (externo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    $queries[] = <<<SQL
CREATE TABLE IF NOT EXISTS pessoa_email_destino (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  externo_id INT UNSIGNED DEFAULT NULL,
  email VARCHAR(255) NOT NULL,
  id_pessoa INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY fk_pessoa_email_destino_pessoa (id_pessoa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    $queries[] = <<<SQL
CREATE TABLE IF NOT EXISTS pessoa_telefone_destino (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  externo_id INT UNSIGNED DEFAULT NULL,
  telefone VARCHAR(15) NOT NULL,
  id_pessoa INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY fk_pessoa_telefone_destino_pessoa (id_pessoa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    $queries[] = <<<SQL
CREATE TABLE IF NOT EXISTS pessoa_endereco_destino (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  externo_id INT UNSIGNED DEFAULT NULL,
  descricao VARCHAR(150) NOT NULL,
  logradouro VARCHAR(150) NOT NULL,
  numero VARCHAR(10) NOT NULL,
  complemento VARCHAR(50) DEFAULT NULL,
  bairro VARCHAR(100) NOT NULL,
  cep VARCHAR(9) NOT NULL,
  cidade VARCHAR(100) NOT NULL,
  estado CHAR(2) NOT NULL,
  id_pessoa INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY fk_pessoa_endereco_destino_pessoa (id_pessoa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    $queries[] = <<<SQL
CREATE TABLE IF NOT EXISTS mapeamento_pessoas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_origem INT UNSIGNED NOT NULL,
  id_destino INT UNSIGNED NOT NULL,
  criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_origem (id_origem)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    foreach ($queries as $q) {
        if (!$destino->query($q)) {
            throw new Exception("Erro criando estrutura destino: " . $destino->error);
        }
    }
}

/*Entendendo melhor o mapeamento:
    Essa função grava o mapeamento entre os IDs das pessoas na tabela de origem e destino, por meio de uma tabela chamada mapeamento_pessoas.
    Ela recebe três parâmetros: a conexão com o banco de dados de destino ($destino), o ID da pessoa na tabela de origem ($id_origem) e o ID correspondente na tabela de destino ($id_destino).
    A função prepara uma instrução SQL para inserir ou atualizar o mapeamento na tabela mapeamento_pessoas.
    Se o ID da pessoa de origem já existir na tabela, o ID da pessoa de destino será atualizado. Caso contrário, um novo registro será inserido.
    A função utiliza prepared statements para evitar injeção de SQL e garantir a segurança dos dados.
*/

function gravar_mapeamento($destino, $id_origem, $id_destino) {
    $sql = "INSERT INTO mapeamento_pessoas (id_origem, id_destino) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE id_destino = VALUES(id_destino)";
    $stmt = $destino->prepare($sql);
    if (!$stmt) throw new Exception("Prepare gravar_mapeamento falhou: " . $destino->error);
    $stmt->bind_param('ii', $id_origem, $id_destino);
    $ok = $stmt->execute();
    if (!$ok) {
        log_msg("Erro gravar_mapeamento id_origem={$id_origem}: " . $stmt->error);
    }
    $stmt->close();
}

function carregar_mapeamento_em_memoria($destino) {
    $map = [];
    $res = $destino->query("SELECT id_origem, id_destino FROM mapeamento_pessoas");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $map[(int)$r['id_origem']] = (int)$r['id_destino'];
        }
    }
    return $map;
}
?>