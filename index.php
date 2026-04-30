<?php
declare(strict_types=1);

session_start();

const DB_DIR = __DIR__ . '/data';
const DB_FILE = DB_DIR . '/pcp_usinagem.sqlite';

$configFile = __DIR__ . '/config.php';
if (is_file($configFile)) {
    require_once $configFile;
}

if (!is_dir(DB_DIR)) {
    mkdir(DB_DIR, 0775, true);
}

function dbDriver(): string
{
    return defined('DB_DRIVER') ? strtolower((string)DB_DRIVER) : 'sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (dbDriver() === 'mysql') {
        $host = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
        $port = defined('DB_PORT') ? DB_PORT : 3306;
        $name = defined('DB_NAME') ? DB_NAME : 'pcp_usinagem';
        $user = defined('DB_USER') ? DB_USER : 'root';
        $pass = defined('DB_PASS') ? DB_PASS : '';
        $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $pdo = new PDO($dsn, $user, $pass);
    } else {
        $pdo = new PDO('sqlite:' . DB_FILE);
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if (dbDriver() === 'sqlite') {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

function h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function moneyNumber(string $key): float
{
    $raw = str_replace(',', '.', $_POST[$key] ?? '0');
    return is_numeric($raw) ? (float)$raw : 0.0;
}

function redirect(string $to = 'index.php'): never
{
    header('Location: ' . $to);
    exit;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function checkCsrf(): void
{
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? null)) {
        http_response_code(419);
        exit('Sessão expirada. Recarregue a página e tente novamente.');
    }
}

function flash(?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $current = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $current;
}

function weekStart(?string $date): string
{
    $dt = new DateTime($date ?: date('Y-m-d'));
    $day = (int)$dt->format('N');
    if ($day > 1) {
        $dt->modify('-' . ($day - 1) . ' days');
    }
    return $dt->format('Y-m-d');
}

function brDate(?string $date): string
{
    if (!$date) {
        return '-';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt ? $dt->format('d/m/Y') : $date;
}

function dayName(?string $date): string
{
    if (!$date) {
        return '-';
    }
    $names = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
    return $names[(int)(new DateTime($date))->format('w')];
}

function isLate(array $row): bool
{
    return ($row['data_usinagem'] ?? '') < date('Y-m-d') && ($row['status'] ?? '') !== 'Concluído';
}

function progressOf(array $row): int
{
    $planned = (float)($row['qtd_planejada'] ?? 0);
    $done = (float)($row['qtd_produzida'] ?? 0);
    if ($planned <= 0) {
        return ($row['status'] ?? '') === 'Concluído' ? 100 : 0;
    }
    return min(100, (int)round(($done / $planned) * 100));
}

function setupDatabase(): void
{
    $pdo = db();

    if (dbDriver() === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS maquinas (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                codigo VARCHAR(50) NULL,
                nome VARCHAR(120) NOT NULL,
                tipo VARCHAR(120) NULL,
                horas_semana DECIMAL(10,2) NOT NULL DEFAULT 48,
                ativa TINYINT(1) NOT NULL DEFAULT 1,
                criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_maquinas_nome (nome)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS operacoes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                codigo VARCHAR(50) NULL,
                nome VARCHAR(120) NOT NULL,
                categoria VARCHAR(120) NULL,
                tempo_padrao DECIMAL(10,2) NOT NULL DEFAULT 0,
                ativa TINYINT(1) NOT NULL DEFAULT 1,
                criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_operacoes_nome (nome)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS programacoes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                data_usinagem DATE NOT NULL,
                semana_inicio DATE NOT NULL,
                maquina_id INT UNSIGNED NULL,
                operacao_id INT UNSIGNED NULL,
                turno VARCHAR(40) NOT NULL,
                operador VARCHAR(120) NULL,
                op VARCHAR(80) NULL,
                pedido VARCHAR(80) NULL,
                cliente VARCHAR(160) NULL,
                codigo_peca VARCHAR(100) NULL,
                descricao_peca VARCHAR(255) NULL,
                material VARCHAR(160) NULL,
                qtd_planejada DECIMAL(12,2) NOT NULL DEFAULT 0,
                qtd_produzida DECIMAL(12,2) NOT NULL DEFAULT 0,
                tempo_previsto DECIMAL(10,2) NOT NULL DEFAULT 0,
                tempo_real DECIMAL(10,2) NOT NULL DEFAULT 0,
                prioridade ENUM('Alta','Média','Baixa') NOT NULL DEFAULT 'Média',
                status ENUM('Planejado','Liberado','Em andamento','Concluído','Atrasado','Pausado') NOT NULL DEFAULT 'Planejado',
                observacao TEXT NULL,
                criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_programacoes_semana (semana_inicio),
                KEY idx_programacoes_data (data_usinagem),
                KEY idx_programacoes_maquina (maquina_id),
                KEY idx_programacoes_status (status),
                KEY idx_programacoes_prioridade (prioridade),
                CONSTRAINT fk_programacoes_maquinas FOREIGN KEY (maquina_id) REFERENCES maquinas(id) ON DELETE SET NULL,
                CONSTRAINT fk_programacoes_operacoes FOREIGN KEY (operacao_id) REFERENCES operacoes(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS maquinas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                codigo TEXT,
                nome TEXT NOT NULL UNIQUE,
                tipo TEXT,
                horas_semana REAL NOT NULL DEFAULT 48,
                ativa INTEGER NOT NULL DEFAULT 1,
                criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS operacoes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                codigo TEXT,
                nome TEXT NOT NULL UNIQUE,
                categoria TEXT,
                tempo_padrao REAL NOT NULL DEFAULT 0,
                ativa INTEGER NOT NULL DEFAULT 1,
                criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS programacoes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                data_usinagem TEXT NOT NULL,
                semana_inicio TEXT NOT NULL,
                maquina_id INTEGER,
                operacao_id INTEGER,
                turno TEXT NOT NULL,
                operador TEXT,
                op TEXT,
                pedido TEXT,
                cliente TEXT,
                codigo_peca TEXT,
                descricao_peca TEXT,
                material TEXT,
                qtd_planejada REAL NOT NULL DEFAULT 0,
                qtd_produzida REAL NOT NULL DEFAULT 0,
                tempo_previsto REAL NOT NULL DEFAULT 0,
                tempo_real REAL NOT NULL DEFAULT 0,
                prioridade TEXT NOT NULL DEFAULT 'Média',
                status TEXT NOT NULL DEFAULT 'Planejado',
                observacao TEXT,
                criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                atualizado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (maquina_id) REFERENCES maquinas(id) ON DELETE SET NULL,
                FOREIGN KEY (operacao_id) REFERENCES operacoes(id) ON DELETE SET NULL
            );
        ");
    }

    $countMachines = (int)$pdo->query('SELECT COUNT(*) FROM maquinas')->fetchColumn();
    if ($countMachines === 0) {
        $stmt = $pdo->prepare('INSERT INTO maquinas (codigo, nome, tipo, horas_semana) VALUES (?, ?, ?, ?)');
        foreach ([
            ['CNC-01', 'Torno CNC 01', 'Torno CNC', 48],
            ['CNC-02', 'Torno CNC 02', 'Torno CNC', 48],
            ['CU-01', 'Centro de Usinagem 01', 'Centro de Usinagem', 48],
            ['CU-02', 'Centro de Usinagem 02', 'Centro de Usinagem', 48],
            ['FRE-01', 'Fresa', 'Fresa', 44],
            ['FUR-01', 'Furadeira', 'Furadeira', 44],
            ['SER-01', 'Serra/Corte', 'Corte', 44],
            ['RET-01', 'Retífica', 'Retífica', 44],
        ] as $row) {
            $stmt->execute($row);
        }
    }

    $countOperations = (int)$pdo->query('SELECT COUNT(*) FROM operacoes')->fetchColumn();
    if ($countOperations === 0) {
        $stmt = $pdo->prepare('INSERT INTO operacoes (codigo, nome, categoria, tempo_padrao) VALUES (?, ?, ?, ?)');
        foreach ([
            ['OPR-001', 'Corte', 'Preparação', 0],
            ['OPR-002', 'Desbaste', 'Usinagem', 0],
            ['OPR-003', 'Furação', 'Usinagem', 0],
            ['OPR-004', 'Rosca', 'Usinagem', 0],
            ['OPR-005', 'Acabamento', 'Usinagem', 0],
            ['OPR-006', 'Inspeção', 'Qualidade', 0],
            ['OPR-007', 'Retrabalho', 'Qualidade', 0],
            ['OPR-008', 'Separação', 'Expedição', 0],
        ] as $row) {
            $stmt->execute($row);
        }
    }
}

function rows(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch();
    return $result ?: null;
}

function machines(): array
{
    return rows('SELECT * FROM maquinas WHERE ativa = 1 ORDER BY nome');
}

function operations(): array
{
    return rows('SELECT * FROM operacoes WHERE ativa = 1 ORDER BY nome');
}

function scheduleQuery(array $filters): array
{
    $where = [];
    $params = [];

    if (($filters['semana'] ?? '') !== '') {
        $where[] = 'p.semana_inicio = :semana';
        $params[':semana'] = weekStart($filters['semana']);
    }
    if (($filters['maquina_id'] ?? '') !== '') {
        $where[] = 'p.maquina_id = :maquina_id';
        $params[':maquina_id'] = (int)$filters['maquina_id'];
    }
    if (($filters['status'] ?? '') !== '') {
        $where[] = 'p.status = :status';
        $params[':status'] = $filters['status'];
    }
    if (($filters['prioridade'] ?? '') !== '') {
        $where[] = 'p.prioridade = :prioridade';
        $params[':prioridade'] = $filters['prioridade'];
    }
    if (($filters['busca'] ?? '') !== '') {
        $where[] = "(p.op LIKE :busca OR p.pedido LIKE :busca OR p.cliente LIKE :busca OR p.codigo_peca LIKE :busca OR p.descricao_peca LIKE :busca OR p.material LIKE :busca OR m.nome LIKE :busca OR o.nome LIKE :busca)";
        $params[':busca'] = '%' . $filters['busca'] . '%';
    }

    $sql = "
        SELECT p.*, m.nome AS maquina_nome, m.codigo AS maquina_codigo, m.horas_semana, o.nome AS operacao_nome
        FROM programacoes p
        LEFT JOIN maquinas m ON m.id = p.maquina_id
        LEFT JOIN operacoes o ON o.id = p.operacao_id
    ";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY p.data_usinagem, m.nome, p.op';

    return rows($sql, $params);
}

function allSchedules(): array
{
    return rows("
        SELECT p.*, m.nome AS maquina_nome, m.codigo AS maquina_codigo, m.horas_semana, o.nome AS operacao_nome
        FROM programacoes p
        LEFT JOIN maquinas m ON m.id = p.maquina_id
        LEFT JOIN operacoes o ON o.id = p.operacao_id
        ORDER BY p.data_usinagem, m.nome, p.op
    ");
}

function handlePost(): void
{
    checkCsrf();
    $action = $_POST['action'] ?? '';
    $pdo = db();

    if ($action === 'save_machine') {
        $id = (int)($_POST['id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        if ($nome === '') {
            flash('Informe o nome da máquina.');
            redirect();
        }
        $params = [
            ':codigo' => trim($_POST['codigo'] ?? ''),
            ':nome' => $nome,
            ':tipo' => trim($_POST['tipo'] ?? ''),
            ':horas_semana' => max(0, moneyNumber('horas_semana')),
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE maquinas SET codigo = :codigo, nome = :nome, tipo = :tipo, horas_semana = :horas_semana WHERE id = :id')->execute($params);
            flash('Máquina atualizada.');
        } else {
            $pdo->prepare('INSERT INTO maquinas (codigo, nome, tipo, horas_semana) VALUES (:codigo, :nome, :tipo, :horas_semana)')->execute($params);
            flash('Máquina cadastrada.');
        }
        redirect();
    }

    if ($action === 'delete_machine') {
        $pdo->prepare('UPDATE maquinas SET ativa = 0 WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Máquina removida do cadastro.');
        redirect();
    }

    if ($action === 'save_operation') {
        $id = (int)($_POST['id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        if ($nome === '') {
            flash('Informe o nome da operação.');
            redirect();
        }
        $params = [
            ':codigo' => trim($_POST['codigo'] ?? ''),
            ':nome' => $nome,
            ':categoria' => trim($_POST['categoria'] ?? ''),
            ':tempo_padrao' => max(0, moneyNumber('tempo_padrao')),
        ];
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE operacoes SET codigo = :codigo, nome = :nome, categoria = :categoria, tempo_padrao = :tempo_padrao WHERE id = :id')->execute($params);
            flash('Operação atualizada.');
        } else {
            $pdo->prepare('INSERT INTO operacoes (codigo, nome, categoria, tempo_padrao) VALUES (:codigo, :nome, :categoria, :tempo_padrao)')->execute($params);
            flash('Operação cadastrada.');
        }
        redirect();
    }

    if ($action === 'delete_operation') {
        $pdo->prepare('UPDATE operacoes SET ativa = 0 WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Operação removida do cadastro.');
        redirect();
    }

    if ($action === 'save_schedule') {
        $id = (int)($_POST['id'] ?? 0);
        $date = $_POST['data_usinagem'] ?: date('Y-m-d');
        $planned = max(0, moneyNumber('qtd_planejada'));
        $done = max(0, moneyNumber('qtd_produzida'));
        $status = $_POST['status'] ?? 'Planejado';
        if ($planned > 0 && $done >= $planned) {
            $status = 'Concluído';
        }

        $params = [
            ':data_usinagem' => $date,
            ':semana_inicio' => weekStart($date),
            ':maquina_id' => (int)($_POST['maquina_id'] ?? 0) ?: null,
            ':operacao_id' => (int)($_POST['operacao_id'] ?? 0) ?: null,
            ':turno' => $_POST['turno'] ?? '1º Turno',
            ':operador' => trim($_POST['operador'] ?? ''),
            ':op' => trim($_POST['op'] ?? ''),
            ':pedido' => trim($_POST['pedido'] ?? ''),
            ':cliente' => trim($_POST['cliente'] ?? ''),
            ':codigo_peca' => trim($_POST['codigo_peca'] ?? ''),
            ':descricao_peca' => trim($_POST['descricao_peca'] ?? ''),
            ':material' => trim($_POST['material'] ?? ''),
            ':qtd_planejada' => $planned,
            ':qtd_produzida' => $done,
            ':tempo_previsto' => max(0, moneyNumber('tempo_previsto')),
            ':tempo_real' => max(0, moneyNumber('tempo_real')),
            ':prioridade' => $_POST['prioridade'] ?? 'Média',
            ':status' => $status,
            ':observacao' => trim($_POST['observacao'] ?? ''),
        ];

        if ($params[':op'] === '' && $params[':descricao_peca'] === '') {
            flash('Preencha pelo menos a OP ou a descrição da peça.');
            redirect();
        }

        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare("
                UPDATE programacoes SET
                    data_usinagem = :data_usinagem, semana_inicio = :semana_inicio, maquina_id = :maquina_id, operacao_id = :operacao_id,
                    turno = :turno, operador = :operador, op = :op, pedido = :pedido, cliente = :cliente, codigo_peca = :codigo_peca,
                    descricao_peca = :descricao_peca, material = :material, qtd_planejada = :qtd_planejada, qtd_produzida = :qtd_produzida,
                    tempo_previsto = :tempo_previsto, tempo_real = :tempo_real, prioridade = :prioridade, status = :status,
                    observacao = :observacao, atualizado_em = CURRENT_TIMESTAMP
                WHERE id = :id
            ")->execute($params);
            flash('Programação atualizada.');
        } else {
            $pdo->prepare("
                INSERT INTO programacoes (
                    data_usinagem, semana_inicio, maquina_id, operacao_id, turno, operador, op, pedido, cliente, codigo_peca,
                    descricao_peca, material, qtd_planejada, qtd_produzida, tempo_previsto, tempo_real, prioridade, status, observacao
                ) VALUES (
                    :data_usinagem, :semana_inicio, :maquina_id, :operacao_id, :turno, :operador, :op, :pedido, :cliente, :codigo_peca,
                    :descricao_peca, :material, :qtd_planejada, :qtd_produzida, :tempo_previsto, :tempo_real, :prioridade, :status, :observacao
                )
            ")->execute($params);
            flash('Programação cadastrada.');
        }
        redirect();
    }

    if ($action === 'delete_schedule') {
        $pdo->prepare('DELETE FROM programacoes WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Programação excluída.');
        redirect();
    }

    if ($action === 'quick_status') {
        $id = (int)$_POST['id'];
        $status = $_POST['status'] ?? 'Planejado';
        $row = row('SELECT qtd_planejada, qtd_produzida FROM programacoes WHERE id = ?', [$id]);
        if ($status === 'Concluído' && $row && (float)$row['qtd_planejada'] > 0) {
            $pdo->prepare('UPDATE programacoes SET status = ?, qtd_produzida = qtd_planejada, atualizado_em = CURRENT_TIMESTAMP WHERE id = ?')->execute([$status, $id]);
        } else {
            $pdo->prepare('UPDATE programacoes SET status = ?, atualizado_em = CURRENT_TIMESTAMP WHERE id = ?')->execute([$status, $id]);
        }
        flash('Status atualizado.');
        redirect();
    }

    if ($action === 'record_production') {
        $id = (int)$_POST['id'];
        $done = max(0, moneyNumber('qtd_produzida'));
        $hours = max(0, moneyNumber('tempo_real'));
        $row = row('SELECT qtd_planejada FROM programacoes WHERE id = ?', [$id]);
        $status = $done > 0 ? 'Em andamento' : 'Planejado';
        if ($row && (float)$row['qtd_planejada'] > 0 && $done >= (float)$row['qtd_planejada']) {
            $status = 'Concluído';
        }
        $pdo->prepare('UPDATE programacoes SET qtd_produzida = ?, tempo_real = ?, status = ?, atualizado_em = CURRENT_TIMESTAMP WHERE id = ?')->execute([$done, $hours, $status, $id]);
        flash('Produção registrada.');
        redirect();
    }

    if ($action === 'mark_late') {
        $pdo->prepare("UPDATE programacoes SET status = 'Atrasado', atualizado_em = CURRENT_TIMESTAMP WHERE data_usinagem < ? AND status <> 'Concluído'")->execute([date('Y-m-d')]);
        flash('Programações atrasadas atualizadas.');
        redirect();
    }

    redirect();
}

function exportExcel(): never
{
    $schedules = allSchedules();
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="PCP_Usinagem_Invel_Tabela.xls"');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="UTF-8"><style>table{border-collapse:collapse}td,th{border:1px solid #999;padding:5px}th{background:#d9e2ec}</style></head><body>';
    echo '<h2>Programação PCP de Usinagem</h2><table><thead><tr>';
    foreach (['Data', 'Dia', 'Semana', 'Máquina', 'Turno', 'OP', 'Pedido', 'Cliente', 'Código Peça', 'Descrição Peça', 'Operação', 'Material', 'Qtd Planejada', 'Qtd Produzida', 'Progresso (%)', 'Tempo Previsto (h)', 'Tempo Real (h)', 'Operador', 'Prioridade', 'Status', 'Observação'] as $head) {
        echo '<th>' . h($head) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($schedules as $p) {
        echo '<tr>';
        foreach ([
            brDate($p['data_usinagem']), dayName($p['data_usinagem']), brDate($p['semana_inicio']), $p['maquina_nome'], $p['turno'], $p['op'], $p['pedido'],
            $p['cliente'], $p['codigo_peca'], $p['descricao_peca'], $p['operacao_nome'], $p['material'], $p['qtd_planejada'], $p['qtd_produzida'],
            progressOf($p), $p['tempo_previsto'], $p['tempo_real'], $p['operador'], $p['prioridade'], $p['status'], $p['observacao'],
        ] as $cell) {
            echo '<td>' . h((string)$cell) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></body></html>';
    exit;
}

function backupJson(): never
{
    $data = [
        'sistema' => 'PCP de Usinagem Invel PHP',
        'gerado_em' => date('c'),
        'programacoes' => allSchedules(),
        'maquinas' => rows('SELECT * FROM maquinas ORDER BY nome'),
        'operacoes' => rows('SELECT * FROM operacoes ORDER BY nome'),
    ];
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="Banco_PCP_Invel_Usinagem.json"');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    setupDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        handlePost();
    }
    if (($_GET['download'] ?? '') === 'excel') {
        exportExcel();
    }
    if (($_GET['download'] ?? '') === 'backup') {
        backupJson();
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo '<h1>Erro no sistema</h1><p>' . h($e->getMessage()) . '</p>';
    exit;
}

$filters = [
    'semana' => $_GET['semana'] ?? weekStart(date('Y-m-d')),
    'maquina_id' => $_GET['maquina_id'] ?? '',
    'status' => $_GET['status'] ?? '',
    'prioridade' => $_GET['prioridade'] ?? '',
    'busca' => trim($_GET['busca'] ?? ''),
];
$list = scheduleQuery($filters);
$machines = machines();
$operations = operations();
$editingMachine = isset($_GET['edit_machine']) ? row('SELECT * FROM maquinas WHERE id = ?', [(int)$_GET['edit_machine']]) : null;
$editingOperation = isset($_GET['edit_operation']) ? row('SELECT * FROM operacoes WHERE id = ?', [(int)$_GET['edit_operation']]) : null;
$editingSchedule = isset($_GET['edit_schedule']) ? row('SELECT * FROM programacoes WHERE id = ?', [(int)$_GET['edit_schedule']]) : null;

$totalOps = count($list);
$hours = array_sum(array_map(fn($p) => (float)$p['tempo_previsto'], $list));
$plannedQty = array_sum(array_map(fn($p) => (float)$p['qtd_planejada'], $list));
$doneQty = array_sum(array_map(fn($p) => (float)$p['qtd_produzida'], $list));
$progress = $plannedQty > 0 ? (int)round(($doneQty / $plannedQty) * 100) : 0;
$lateCount = count(array_filter($list, fn($p) => $p['status'] === 'Atrasado' || isLate($p)));
$doneCount = count(array_filter($list, fn($p) => $p['status'] === 'Concluído'));
$capacity = 0.0;
foreach (array_unique(array_filter(array_column($list, 'maquina_id'))) as $mid) {
    $machine = row('SELECT horas_semana FROM maquinas WHERE id = ?', [(int)$mid]);
    $capacity += (float)($machine['horas_semana'] ?? 48);
}
$occupation = $capacity > 0 ? (int)round(($hours / $capacity) * 100) : 0;
$flash = flash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema PCP de Usinagem - PHP</title>
    <style>
        :root { --blue:#1e3a8a; --blue2:#2563eb; --bg:#f1f5f9; --card:#fff; --text:#0f172a; --muted:#64748b; --border:#cbd5e1; --green:#16a34a; --orange:#d97706; --red:#dc2626; --purple:#7c3aed; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: Arial, Helvetica, sans-serif; background:var(--bg); color:var(--text); }
        header { background:#0f172a; color:#fff; padding:22px; }
        header h1 { margin:0; font-size:26px; }
        header p { margin:6px 0 0; opacity:.9; }
        main { width:min(1450px,96%); margin:22px auto; }
        .grid { display:grid; grid-template-columns:repeat(6,1fr); gap:14px; margin-bottom:18px; }
        .indicator, .card { background:var(--card); border:1px solid var(--border); border-radius:10px; padding:16px; }
        .indicator span { display:block; color:var(--muted); font-size:12px; font-weight:bold; text-transform:uppercase; }
        .indicator strong { display:block; margin-top:8px; font-size:28px; }
        .card { margin-bottom:18px; }
        .card h2 { margin:0 0 6px; font-size:21px; }
        .desc { margin:0 0 14px; color:var(--muted); font-size:14px; }
        .form-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; }
        label { display:flex; flex-direction:column; gap:6px; font-size:13px; font-weight:bold; color:#334155; }
        input, select, textarea { width:100%; border:1px solid var(--border); border-radius:8px; padding:9px; font-size:14px; background:#fff; }
        textarea { min-height:40px; resize:vertical; }
        .col-2 { grid-column:span 2; }
        .col-4 { grid-column:span 4; }
        .buttons { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; justify-content:flex-end; }
        button, .button { border:0; border-radius:8px; padding:9px 12px; cursor:pointer; font-weight:bold; font-size:14px; text-decoration:none; display:inline-block; }
        .primary { background:var(--blue); color:#fff; }
        .secondary { background:#e2e8f0; color:#0f172a; }
        .danger { background:#fee2e2; color:var(--red); }
        .green { background:#dcfce7; color:var(--green); }
        .purple { background:#ede9fe; color:var(--purple); }
        .filters { display:grid; grid-template-columns:1fr 1fr 1fr 1fr 2fr; gap:12px; margin-bottom:14px; }
        .status-line { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:12px; }
        .status-box { background:#f8fafc; border:1px solid var(--border); border-radius:8px; padding:12px; font-size:13px; }
        .status-box b { display:block; font-size:19px; margin-top:4px; }
        .table-wrap { overflow-x:auto; border:1px solid var(--border); border-radius:10px; background:#fff; }
        table { width:100%; min-width:1180px; border-collapse:collapse; }
        th { background:#e2e8f0; color:#334155; text-align:left; padding:10px; font-size:12px; text-transform:uppercase; }
        td { border-top:1px solid #e2e8f0; padding:10px; vertical-align:top; font-size:14px; }
        .badge { display:inline-block; padding:4px 8px; border-radius:999px; font-size:12px; font-weight:bold; white-space:nowrap; }
        .Alta, .Atrasado { background:#fee2e2; color:var(--red); }
        .Média { background:#fef3c7; color:var(--orange); }
        .Baixa, .Concluído { background:#dcfce7; color:var(--green); }
        .Planejado, .Pausado { background:#e2e8f0; color:#334155; }
        .Liberado { background:#ede9fe; color:var(--purple); }
        .Em-andamento { background:#dbeafe; color:var(--blue); }
        .progress { height:8px; background:#e2e8f0; border-radius:999px; overflow:hidden; margin-top:6px; }
        .progress div { height:100%; background:var(--green); }
        .mini-list { display:grid; gap:8px; margin-top:12px; }
        .mini-item { display:flex; align-items:center; justify-content:space-between; gap:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px; }
        .flash { background:#ecfdf5; border:1px solid #bbf7d0; color:#166534; border-radius:8px; padding:10px 12px; margin-bottom:14px; }
        .empty { border:1px dashed var(--border); background:#f8fafc; border-radius:10px; padding:20px; text-align:center; color:var(--muted); }
        .inline-form { display:inline-flex; gap:6px; flex-wrap:wrap; align-items:center; margin:2px 0; }
        .inline-form input { width:86px; padding:7px; }
        .inline-form button, .inline-form .button { padding:7px 9px; font-size:12px; }
        @media (max-width:1000px) { .grid, .form-grid, .filters, .status-line { grid-template-columns:repeat(2,1fr); } .col-2, .col-4 { grid-column:span 2; } }
        @media (max-width:650px) { .grid, .form-grid, .filters, .status-line { grid-template-columns:1fr; } .col-2, .col-4 { grid-column:span 1; } button, .button { width:100%; } .mini-item { align-items:stretch; flex-direction:column; } }
    </style>
</head>
<body>
<header>
    <h1>Sistema PCP de Usinagem</h1>
    <p>Versão PHP com banco SQLite local</p>
</header>
<main>
    <?php if ($flash): ?><div class="flash"><?= h($flash) ?></div><?php endif; ?>

    <section class="grid">
        <div class="indicator"><span>OPs filtradas</span><strong><?= $totalOps ?></strong></div>
        <div class="indicator"><span>Horas previstas</span><strong><?= h((string)$hours) ?>h</strong></div>
        <div class="indicator"><span>Progresso</span><strong><?= $progress ?>%</strong></div>
        <div class="indicator"><span>Atrasadas</span><strong><?= $lateCount ?></strong></div>
        <div class="indicator"><span>Concluídas</span><strong><?= $doneCount ?></strong></div>
        <div class="indicator"><span>Ocupação</span><strong><?= $occupation ?>%</strong></div>
    </section>

    <section class="card">
        <h2>Banco de dados e exportação</h2>
        <p class="desc">Banco: <?= h(DB_FILE) ?></p>
        <div class="status-line">
            <div class="status-box">Programações <b><?= (int)db()->query('SELECT COUNT(*) FROM programacoes')->fetchColumn() ?></b></div>
            <div class="status-box">Máquinas <b><?= count($machines) ?></b></div>
            <div class="status-box">Operações <b><?= count($operations) ?></b></div>
        </div>
        <div class="buttons" style="justify-content:flex-start;">
            <a class="button green" href="?download=excel">Exportar tabela Excel</a>
            <a class="button secondary" href="?download=backup">Salvar backup</a>
        </div>
    </section>

    <section class="card">
        <h2><?= $editingMachine ? 'Editar máquina' : 'Cadastro de máquinas' ?></h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_machine">
            <input type="hidden" name="id" value="<?= h((string)($editingMachine['id'] ?? '')) ?>">
            <div class="form-grid">
                <label>Código <input name="codigo" value="<?= h($editingMachine['codigo'] ?? '') ?>"></label>
                <label>Nome <input name="nome" required value="<?= h($editingMachine['nome'] ?? '') ?>"></label>
                <label>Tipo <input name="tipo" value="<?= h($editingMachine['tipo'] ?? '') ?>"></label>
                <label>Horas/semana <input type="number" step="0.5" min="0" name="horas_semana" value="<?= h((string)($editingMachine['horas_semana'] ?? 48)) ?>"></label>
            </div>
            <div class="buttons">
                <?php if ($editingMachine): ?><a class="button secondary" href="index.php">Cancelar</a><?php endif; ?>
                <button class="primary"><?= $editingMachine ? 'Salvar máquina' : 'Cadastrar máquina' ?></button>
            </div>
        </form>
        <div class="mini-list">
            <?php foreach ($machines as $m): ?>
                <div class="mini-item">
                    <div><b><?= h($m['nome']) ?></b><br><small><?= h($m['codigo']) ?> · <?= h($m['tipo']) ?> · <?= h((string)$m['horas_semana']) ?>h/semana</small></div>
                    <div>
                        <a class="button secondary" href="?edit_machine=<?= (int)$m['id'] ?>">Editar</a>
                        <form class="inline-form" method="post" onsubmit="return confirm('Remover esta máquina do cadastro?')">
                            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="delete_machine">
                            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                            <button class="danger">Remover</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <h2><?= $editingOperation ? 'Editar operação' : 'Cadastro de operações' ?></h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_operation">
            <input type="hidden" name="id" value="<?= h((string)($editingOperation['id'] ?? '')) ?>">
            <div class="form-grid">
                <label>Código <input name="codigo" value="<?= h($editingOperation['codigo'] ?? '') ?>"></label>
                <label>Nome <input name="nome" required value="<?= h($editingOperation['nome'] ?? '') ?>"></label>
                <label>Categoria <input name="categoria" value="<?= h($editingOperation['categoria'] ?? 'Usinagem') ?>"></label>
                <label>Tempo padrão (h) <input type="number" step="0.1" min="0" name="tempo_padrao" value="<?= h((string)($editingOperation['tempo_padrao'] ?? 0)) ?>"></label>
            </div>
            <div class="buttons">
                <?php if ($editingOperation): ?><a class="button secondary" href="index.php">Cancelar</a><?php endif; ?>
                <button class="primary"><?= $editingOperation ? 'Salvar operação' : 'Cadastrar operação' ?></button>
            </div>
        </form>
        <div class="mini-list">
            <?php foreach ($operations as $o): ?>
                <div class="mini-item">
                    <div><b><?= h($o['nome']) ?></b><br><small><?= h($o['codigo']) ?> · <?= h($o['categoria']) ?> · <?= h((string)$o['tempo_padrao']) ?>h padrão</small></div>
                    <div>
                        <a class="button secondary" href="?edit_operation=<?= (int)$o['id'] ?>">Editar</a>
                        <form class="inline-form" method="post" onsubmit="return confirm('Remover esta operação do cadastro?')">
                            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="delete_operation">
                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <button class="danger">Remover</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <h2><?= $editingSchedule ? 'Editar programação' : 'Nova programação' ?></h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_schedule">
            <input type="hidden" name="id" value="<?= h((string)($editingSchedule['id'] ?? '')) ?>">
            <div class="form-grid">
                <label>Data <input type="date" name="data_usinagem" value="<?= h($editingSchedule['data_usinagem'] ?? date('Y-m-d')) ?>"></label>
                <label>Máquina <select name="maquina_id"><?php foreach ($machines as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)($editingSchedule['maquina_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= h($m['nome']) ?></option><?php endforeach; ?></select></label>
                <label>Turno <select name="turno"><?php foreach (['1º Turno', '2º Turno', '3º Turno', 'Administrativo'] as $turn): ?><option <?= ($editingSchedule['turno'] ?? '1º Turno') === $turn ? 'selected' : '' ?>><?= h($turn) ?></option><?php endforeach; ?></select></label>
                <label>Operador <input name="operador" value="<?= h($editingSchedule['operador'] ?? '') ?>"></label>
                <label>OP <input name="op" value="<?= h($editingSchedule['op'] ?? '') ?>"></label>
                <label>Pedido <input name="pedido" value="<?= h($editingSchedule['pedido'] ?? '') ?>"></label>
                <label>Cliente <input name="cliente" value="<?= h($editingSchedule['cliente'] ?? '') ?>"></label>
                <label>Código peça <input name="codigo_peca" value="<?= h($editingSchedule['codigo_peca'] ?? '') ?>"></label>
                <label class="col-2">Descrição peça <input name="descricao_peca" value="<?= h($editingSchedule['descricao_peca'] ?? '') ?>"></label>
                <label>Operação <select name="operacao_id"><?php foreach ($operations as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (int)($editingSchedule['operacao_id'] ?? 0) === (int)$o['id'] ? 'selected' : '' ?>><?= h($o['nome']) ?></option><?php endforeach; ?></select></label>
                <label>Material <input name="material" value="<?= h($editingSchedule['material'] ?? '') ?>"></label>
                <label>Qtd. planejada <input type="number" step="0.01" min="0" name="qtd_planejada" value="<?= h((string)($editingSchedule['qtd_planejada'] ?? 0)) ?>"></label>
                <label>Qtd. produzida <input type="number" step="0.01" min="0" name="qtd_produzida" value="<?= h((string)($editingSchedule['qtd_produzida'] ?? 0)) ?>"></label>
                <label>Tempo previsto <input type="number" step="0.1" min="0" name="tempo_previsto" value="<?= h((string)($editingSchedule['tempo_previsto'] ?? 0)) ?>"></label>
                <label>Tempo real <input type="number" step="0.1" min="0" name="tempo_real" value="<?= h((string)($editingSchedule['tempo_real'] ?? 0)) ?>"></label>
                <label>Prioridade <select name="prioridade"><?php foreach (['Alta', 'Média', 'Baixa'] as $prio): ?><option <?= ($editingSchedule['prioridade'] ?? 'Média') === $prio ? 'selected' : '' ?>><?= h($prio) ?></option><?php endforeach; ?></select></label>
                <label>Status <select name="status"><?php foreach (['Planejado', 'Liberado', 'Em andamento', 'Concluído', 'Atrasado', 'Pausado'] as $st): ?><option <?= ($editingSchedule['status'] ?? 'Planejado') === $st ? 'selected' : '' ?>><?= h($st) ?></option><?php endforeach; ?></select></label>
                <label class="col-2">Observação <textarea name="observacao"><?= h($editingSchedule['observacao'] ?? '') ?></textarea></label>
            </div>
            <div class="buttons">
                <?php if ($editingSchedule): ?><a class="button secondary" href="index.php">Cancelar</a><?php endif; ?>
                <button class="primary"><?= $editingSchedule ? 'Salvar programação' : 'Cadastrar programação' ?></button>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Controle da programação</h2>
        <form class="filters" method="get">
            <label>Semana <input type="date" name="semana" value="<?= h($filters['semana']) ?>"></label>
            <label>Máquina <select name="maquina_id"><option value="">Todas</option><?php foreach ($machines as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (string)$filters['maquina_id'] === (string)$m['id'] ? 'selected' : '' ?>><?= h($m['nome']) ?></option><?php endforeach; ?></select></label>
            <label>Status <select name="status"><option value="">Todos</option><?php foreach (['Planejado', 'Liberado', 'Em andamento', 'Concluído', 'Atrasado', 'Pausado'] as $st): ?><option <?= $filters['status'] === $st ? 'selected' : '' ?>><?= h($st) ?></option><?php endforeach; ?></select></label>
            <label>Prioridade <select name="prioridade"><option value="">Todas</option><?php foreach (['Alta', 'Média', 'Baixa'] as $prio): ?><option <?= $filters['prioridade'] === $prio ? 'selected' : '' ?>><?= h($prio) ?></option><?php endforeach; ?></select></label>
            <label>Buscar <input name="busca" value="<?= h($filters['busca']) ?>" placeholder="OP, peça, cliente, material"></label>
            <div class="buttons col-4" style="justify-content:flex-start;">
                <button class="primary">Filtrar</button>
                <a class="button secondary" href="index.php">Limpar filtros</a>
            </div>
        </form>
        <form method="post" class="inline-form">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="mark_late">
            <button class="purple">Atualizar atrasadas</button>
        </form>

        <?php if (!$list): ?>
            <div class="empty">Nenhuma programação encontrada.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Data</th><th>Máquina</th><th>OP / Pedido</th><th>Peça</th><th>Operação</th><th>Qtd</th><th>Horas</th><th>Prioridade</th><th>Status</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($list as $p): ?>
                        <?php $statusClass = str_replace(' ', '-', $p['status']); ?>
                        <tr>
                            <td><b><?= h(dayName($p['data_usinagem'])) ?></b><br><?= h(brDate($p['data_usinagem'])) ?></td>
                            <td><b><?= h($p['maquina_nome'] ?? '-') ?></b><br><?= h($p['turno']) ?></td>
                            <td><b><?= h($p['op'] ?: '-') ?></b><br><?= h($p['pedido'] ?: '-') ?></td>
                            <td><b><?= h($p['codigo_peca'] ?: '-') ?></b> · <?= h($p['descricao_peca'] ?: '-') ?><br><small>Cliente: <?= h($p['cliente'] ?: '-') ?> | Material: <?= h($p['material'] ?: '-') ?></small></td>
                            <td><?= h($p['operacao_nome'] ?? '-') ?><br><small>Operador: <?= h($p['operador'] ?: '-') ?></small></td>
                            <td><?= h((string)$p['qtd_produzida']) ?>/<?= h((string)$p['qtd_planejada']) ?><div class="progress"><div style="width:<?= progressOf($p) ?>%"></div></div></td>
                            <td>Prev.: <?= h((string)$p['tempo_previsto']) ?>h<br><small>Real: <?= h((string)$p['tempo_real']) ?>h</small></td>
                            <td><span class="badge <?= h($p['prioridade']) ?>"><?= h($p['prioridade']) ?></span></td>
                            <td><span class="badge <?= h($statusClass) ?>"><?= h($p['status']) ?></span><?php if (isLate($p)): ?><br><small>Atrasada pela data</small><?php endif; ?></td>
                            <td>
                                <a class="button secondary" href="?edit_schedule=<?= (int)$p['id'] ?>">Editar</a>
                                <form class="inline-form" method="post">
                                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="record_production">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <input type="number" step="0.01" min="0" name="qtd_produzida" value="<?= h((string)$p['qtd_produzida']) ?>" title="Quantidade produzida">
                                    <input type="number" step="0.1" min="0" name="tempo_real" value="<?= h((string)$p['tempo_real']) ?>" title="Tempo real">
                                    <button class="green">Produção</button>
                                </form>
                                <?php foreach (['Em andamento' => 'Iniciar', 'Pausado' => 'Pausar', 'Concluído' => 'Concluir'] as $st => $label): ?>
                                    <form class="inline-form" method="post">
                                        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="quick_status">
                                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                        <input type="hidden" name="status" value="<?= h($st) ?>">
                                        <button class="<?= $st === 'Concluído' ? 'green' : 'secondary' ?>"><?= h($label) ?></button>
                                    </form>
                                <?php endforeach; ?>
                                <form class="inline-form" method="post" onsubmit="return confirm('Excluir esta programação?')">
                                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete_schedule">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <button class="danger">Excluir</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
