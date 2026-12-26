<?php
//ini_set('display_errors', 1);
//error_reporting(E_ALL);
session_start();
include_once "services/database.php";
include_once "services/funcao.php";
include_once 'logs/registrar_logs.php';
include_once "services/crud.php";
include_once "services/crud-adm.php";
include_once "validar_2fa.php";
include_once "services/CSRF_Protect.php";
include_once 'services/checa_login_adm.php';
$csrf = new CSRF_Protect();

checa_login_adm();

function abrirJogoIGameWin($username, $saldo)
{
    global $mysqli;
    
    // Buscar o jogo Sweet Kingdom
    $stmt = $mysqli->prepare("SELECT game_code, provider FROM games WHERE game_name LIKE '%sweet%kingdom%' AND api = 'iGameWin' LIMIT 1");
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $game_code = $row['game_code'];
        $provider = $row['provider'];
        
        $config_stmt = $mysqli->prepare("SELECT * FROM igamewin WHERE ativo = 1 LIMIT 1");
        $config_stmt->execute();
        $config = $config_stmt->get_result()->fetch_assoc();
        
        if ($config) {
            $dataRequest = array(
                "method"        => "game_launch",
                "agent_code"    => $config['agent_code'],
                "agent_token"   => $config['agent_token'],
                "user_code"     => $username,
                "provider_code" => $provider,
                "game_code"     => $game_code,
                "lang"          => "pt"
            );
            
            $json_data = json_encode($dataRequest);
            
            $ch = curl_init($config['url']);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json_data);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($json_data)
            ]);
            
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($http_code == 200) {
                $data_response = json_decode($response, true);
                if (isset($data_response['launch_url'])) {
                    return $data_response['launch_url'];
                }
            }
            
            throw new Exception("Erro ao abrir jogo: Resposta inválida da API");
        }
        
        throw new Exception("iGameWin não está configurada ou ativa");
    }
    
    throw new Exception("Jogo Sweet Kingdom não encontrado");
}

// ==================== ADICIONADO: FUNÇÃO PARA IGAMEWIN ====================
function registrarInfluencerIGameWin($username)
{
    global $mysqli;
    
    $config_stmt = $mysqli->prepare("SELECT * FROM igamewin WHERE ativo = 1 LIMIT 1");
    $config_stmt->execute();
    $config = $config_stmt->get_result()->fetch_assoc();
    $config_stmt->close();
    
    if (!$config) {
        throw new Exception("iGameWin não está configurada ou ativa");
    }
    
    $dataRequest = array(
        "method"       => "set_demo",
        "agent_code"   => $config['agent_code'],
        "agent_token"  => $config['agent_token'],
        "user_code"    => $username,
        "is_demo"      => 1
    );
    
    $json_data = json_encode($dataRequest);
    
    error_log("==================== INFLUENCER IGAMEWIN REQUEST ====================");
    error_log("[IGAMEWIN] Username: $username");
    error_log("[IGAMEWIN] Endpoint: {$config['url']}");

    
    $ch = curl_init($config['url']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json_data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($json_data)
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    error_log("[IGAMEWIN] HTTP Code: $http_code");
    if ($curl_error) {
        error_log("[IGAMEWIN] cURL Error: $curl_error");
    }
    error_log("[IGAMEWIN] Response: " . ($response ?: 'Empty'));
    error_log("================================================================");
    
    if ($http_code == 200) {
        $data_response = json_decode($response, true);
        if (isset($data_response['status']) && intval($data_response['status']) === 1) {
            return [
                'success' => true,
                'message' => 'Influencer ativado com sucesso',
                'data' => $data_response
            ];
        } else {
            $error_msg = $data_response['msg'] ?? 'Erro desconhecido';
            throw new Exception("API Error: " . $error_msg);
        }
    } else {
        throw new Exception("HTTP $http_code" . ($curl_error ? " - $curl_error" : "") . " - Response: " . substr($response, 0, 200));
    }
}

// Usa o mesmo formato nacional utilizado no login: DDD + celular, sem +55.
function inserirContaDemo($saldo)
{
    global $mysqli;
    for ($tentativa = 0; $tentativa < 20; $tentativa++) {
        $id = random_int(100000000, 999999999);
        $telefone = '119' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $check = $mysqli->prepare("SELECT id FROM usuarios WHERE id = ? OR mobile = ? OR celular = ? OR invite_code = ? LIMIT 1");
        $invite = (string) $id;
        $check->bind_param('isss', $id, $telefone, $telefone, $invite);
        $check->execute();
        $existe = $check->get_result()->num_rows > 0;
        $check->close();
        if ($existe) {
            continue;
        }
        $senha = 'demo' . random_int(1000, 9999);
        $token = bin2hex(random_bytes(32));
        $url = 'https://' . $_SERVER['HTTP_HOST'];
        $stmt = $mysqli->prepare("INSERT INTO usuarios
            (id, mobile, celular, password, saldo, senhaparasacar, url, token, data_registro, invite_code, statusaff, lobby, vip, is_demo, modo_demo)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, 1, 1, 0, 1, 1)");
        $stmt->bind_param('isssdssss', $id, $telefone, $telefone, $senha, $saldo, $senha, $url, $token, $invite);
        try {
            if (!$stmt->execute()) {
                if ($stmt->errno == 1062) {
                    continue;
                }
                throw new RuntimeException($stmt->error);
            }
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() == 1062) {
                continue;
            }
            throw $e;
        } finally {
            $stmt->close();
        }
        return ['id' => $id, 'username' => $telefone, 'password' => $senha,
            'saldo' => $saldo, 'game_url_igamewin' => null, 'igamewin_status' => 'aguardando'];
    }
    throw new RuntimeException('Não foi possível gerar uma identificação disponível.');
}

function criarContasDemo($quantidade, $saldo)
{
    $contas = [];
    $erros = [];
    $ativadas = 0;
    for ($i = 0; $i < $quantidade; $i++) {
        try {
            $conta = inserirContaDemo($saldo);
        } catch (Exception $e) {
            $erros[] = 'Erro ao criar conta ' . ($i + 1) . ': ' . $e->getMessage();
            continue;
        }
        sleep(4);
        try {
            $conta['game_url_igamewin'] = abrirJogoIGameWin($conta['username'], $saldo);
        } catch (Exception $e) {
            $conta['game_url_igamewin_error'] = $e->getMessage();
        }
        sleep(4);
        try {
            registrarInfluencerIGameWin($conta['username']);
            $conta['igamewin_status'] = 'ativo';
            $ativadas++;
        } catch (Exception $e) {
            $conta['igamewin_status'] = 'erro';
            $conta['igamewin_error'] = $e->getMessage();
        }
        $contas[] = $conta;
    }
    return ['sucesso' => count($contas), 'ativadas' => $ativadas,
        'erros' => count($erros), 'contas' => $contas, 'mensagens_erro' => $erros];
}

// A listagem antiga continua disponível enquanto a migração não foi aplicada.
$temMarcacaoDemo = $mysqli->query("SHOW COLUMNS FROM usuarios LIKE 'is_demo'")->num_rows > 0;

$toastType = null;
$toastMessage = '';
$resultado = null;

// VERIFICA SE HÁ MENSAGEM NA SESSÃO (após redirect)
if (isset($_SESSION['toast_type'])) {
    $toastType = $_SESSION['toast_type'];
    unset($_SESSION['toast_type']);
}

if (isset($_SESSION['toast_message'])) {
    $toastMessage = $_SESSION['toast_message'];
    unset($_SESSION['toast_message']);
}

if (isset($_SESSION['resultado'])) {
    $resultado = $_SESSION['resultado'];
    unset($_SESSION['resultado']);
}

// PROCESSA O POST E REDIRECIONA
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['criar_contas'])) {
    $quantidade = intval($_POST['quantidade'] ?? 0);
    $saldo = floatval($_POST['saldo'] ?? -1);
    if (!$csrf->isTokenValid($_POST['_csrf'] ?? '')) {
        http_response_code(403);
        exit('Token de seguranca invalido.');
    }
    
    if (!$temMarcacaoDemo) {
        $_SESSION['toast_type'] = 'error';
        $_SESSION['toast_message'] = 'Aplique a migração 20261002_demo_accounts.sql antes de criar demos.';
    } elseif ($quantidade > 0 && $quantidade <= 100 && is_finite($saldo) && $saldo >= 0) {
        set_time_limit(0);
        $resultado_criacao = criarContasDemo($quantidade, $saldo);
        
        // Salva o resultado na sessão
        $_SESSION['resultado'] = $resultado_criacao;
        
        if ($resultado_criacao['sucesso'] > 0) {
            $_SESSION['toast_type'] = 'success';
            $_SESSION['toast_message'] = "{$resultado_criacao['sucesso']} contas criadas; {$resultado_criacao['ativadas']} ativadas na iGameWin.";
        } else {
            $_SESSION['toast_type'] = 'error';
            $_SESSION['toast_message'] = "Erro ao criar contas demo";
        }
    } else {
        $_SESSION['toast_type'] = 'error';
        $_SESSION['toast_message'] = "Dados inválidos. Quantidade deve ser entre 1 e 100.";
    }
    
    // REDIRECIONA para evitar reenvio do formulário
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

$filtroDemo = $temMarcacaoDemo ? "(is_demo = 1 OR mobile LIKE 'demo%')" : "mobile LIKE 'demo%'";
$contas_demo_qry = "SELECT * FROM usuarios WHERE $filtroDemo ORDER BY data_registro DESC, id DESC LIMIT 50";
$contas_demo_result = mysqli_query($mysqli, $contas_demo_qry);
$contas_demo = [];
while ($row = mysqli_fetch_assoc($contas_demo_result)) {
    $contas_demo[] = $row;
}
?>

<?php include 'partials/html.php'; ?>
<head>
    <?php $title = "Criar Contas Demo em Massa"; ?>
    <?php include 'partials/title-meta.php' ?>
    <?php include 'partials/head-css.php' ?>
    <style>
        .conta-card {
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            background: #191a1a;
        }
        .conta-card:hover {
            background: #191a1a;
        }
        .copy-btn {
            cursor: pointer;
            font-size: 12px;
        }
    </style>
</head>

<body>

    <?php include 'partials/topbar.php' ?>
    <?php include 'partials/startbar.php' ?>

    <div class="page-wrapper">
        <div class="page-content">
            <div class="container-xxl">
                
                <!-- Formulário de Criação -->
                <div class="row justify-content-center mb-4">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Criar Contas Demo em Massa</h4>
                            </div>
                            <div class="card-body">
                                <?php if (!$temMarcacaoDemo): ?>
                                <div class="alert alert-warning">Aplique a migração <code>database/migrations/20261002_demo_accounts.sql</code> no banco antes de criar novas demos.</div>
                                <?php endif; ?>
                                <form method="POST">
                                    <?php $csrf->echoInputField(); ?>
                                    <input type="hidden" name="criar_contas" value="1">
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Quantidade de Contas</label>
                                            <input type="number" name="quantidade" class="form-control" 
                                                min="1" max="100" value="10" required>
                                            <small class="text-muted">Máximo: 100 contas por vez</small>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Saldo Inicial (R$)</label>
                                            <input type="number" name="saldo" class="form-control" 
                                                step="0.01" min="0" value="1000.00" required>
                                            <small class="text-muted">Saldo para cada conta</small>
                                        </div>
                                    </div>
                                    
                                    
                                    <div class="alert alert-warning">
                                        <strong>⏱️ Tempo de Processamento:</strong>
                                        <ul class="mb-0">
                                            <li>Cada conta leva pelo menos <strong>8 segundos</strong>, além do tempo da API</li>
                                            <li>Espera de 4 segundos antes de solicitar o jogo Sweet Kingdom</li>
                                            <li>Espera de 4 segundos antes de ativar o modo demo na iGameWin</li>
                                            <li>Para 10 contas: pelo menos 1 minuto e 20 segundos</li>
                                            <li>Aguarde o processo completo antes de usar as contas</li>
                                        </ul>
                                    </div>
                                    
                                    <div class="alert alert-info">
                                        <strong>ℹ️ Informações - SISTEMA DE CRIAR DEMOS (IGAMEWIN):</strong>
                                        <ul class="mb-0">
                                            <li>Todas as contas terão <strong>statusaff = 1</strong> (Afiliado ativo)</li>
                                            <li>Telefone: <code>11 + 9 + 8 dígitos aleatórios</code> (sem +55)</li>
                                            <li>Senha: <code>demo[4 dígitos]</code></li>
                                            <li>Lobby habilitado automaticamente</li>
                                            <li><strong>🎮 Jogos:</strong> Sweet Kingdom (link solicitado automaticamente)</li>
                                            <li><strong>✅ Ativação na iGameWin</strong> (is_demo = 1)</li>
                                            <li>Resultado da ativação por conta</li>
                                        </ul>
                                    </div>
                                    
                                    <div class="text-center">
                                        <button type="submit" class="btn btn-primary btn-lg" <?= !$temMarcacaoDemo ? 'disabled' : '' ?>>
                                            <i class="fas fa-users"></i> Criar Contas Demo
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($resultado['mensagens_erro'])): ?>
                <div class="alert alert-danger">
                    <?php foreach ($resultado['mensagens_erro'] as $erro): ?>
                    <div><?= htmlspecialchars($erro) ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <!-- Resultado da Criação -->
                <?php if ($resultado && $resultado['sucesso'] > 0): ?>
                <div class="row justify-content-center mb-4">
                    <div class="col-lg-10">
                        <div class="card border-success">
                            <div class="card-header bg-success text-white">
                                <h4 class="card-title text-white mb-0">
                                    ✅ Contas Criadas: <?= $resultado['sucesso'] ?>
                                </h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php foreach ($resultado['contas'] as $conta): ?>
                                    <div class="col-md-6">
                                        <div class="conta-card">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <div>
                                                    <h6 class="mb-1">
                                                        <i class="fas fa-user"></i> Telefone: <?= htmlspecialchars($conta['username']) ?>
                                                    </h6>
                                                    <p class="mb-1">
                                                        <strong>Senha:</strong> 
                                                        <?php $senhaVisivel = empty(password_get_info($conta['password'])['algo']); ?>
                                                    <code><?= $senhaVisivel ? htmlspecialchars($conta['password']) : 'Senha protegida após login' ?></code>
                                                    <?php if ($senhaVisivel): ?>
                                                        <i class="fas fa-copy copy-btn ms-2" 
                                                            onclick="copiarTexto('<?= $conta['password'] ?>')" 
                                                            title="Copiar senha"></i>
                                                    <?php endif; ?>
                                                    </p>
                                                    <p class="mb-1">
                                                        <strong>Saldo:</strong> R$ <?= number_format($conta['saldo'], 2, ',', '.') ?>
                                                    </p>
                                                    <p class="mb-0">
                                                        <strong>ID:</strong> <?= $conta['id'] ?>
                                                    </p>
                                                </div>
                                                <span class="badge bg-success">DEMO</span>
                                            </div>
                                            
                                            <!-- Status iGameWin -->
                                            <div class="mb-2">
                                                <small>
                                                    <strong>iGameWin:</strong>
                                                    <?php if ($conta['igamewin_status'] === 'ativo'): ?>
                                                        <span class="badge bg-success">✓ Ativado</span>
                                                    <?php elseif ($conta['igamewin_status'] === 'erro'): ?>
                                                        <span class="badge bg-danger" title="<?= htmlspecialchars($conta['igamewin_error'] ?? '') ?>">✗ Erro</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning">⏳ Processando...</span>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                            
                                            <?php if (!empty($conta['game_url_igamewin'])): ?>
                                            <div class="mt-2">
                                                <a href="<?= $conta['game_url_igamewin'] ?>" target="_blank" class="btn btn-sm btn-success w-100">
                                                    <i class="fas fa-gamepad"></i> Abrir Sweet Kingdom
                                                </a>
                                            </div>
                                            <?php elseif (isset($conta['game_url_igamewin_error'])): ?>
                                            <div class="mt-2">
                                                <small class="text-danger">❌ <?= htmlspecialchars($conta['game_url_igamewin_error']) ?></small>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="text-center mt-3">
                                    <button class="btn btn-success" onclick="exportarContas()">
                                        <i class="fas fa-download"></i> Exportar Lista
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Contas Demo Existentes -->
                <div class="row justify-content-center">
                    <div class="col-lg-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Últimas 50 Contas Demo</h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Telefone / usuário antigo</th>
                                                <th>Senha</th>
                                                <th>Saldo</th>
                                                <th>Status</th>
                                                <th>Data Criação</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($contas_demo)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center">Nenhuma conta demo encontrada</td>
                                            </tr>
                                            <?php else: ?>
                                            <?php foreach ($contas_demo as $conta): ?>
                                            <tr>
                                                <td><?= $conta['id'] ?></td>
                                                <td><code><?= $conta['mobile'] ?></code></td>
                                                <td>
                                                    <?php $senhaVisivel = empty(password_get_info($conta['password'])['algo']); ?>
                                                    <code><?= $senhaVisivel ? htmlspecialchars($conta['password']) : 'Senha protegida após login' ?></code>
                                                    <?php if ($senhaVisivel): ?>
                                                    <i class="fas fa-copy copy-btn ms-1" 
                                                        onclick="copiarTexto('<?= $conta['password'] ?>')" 
                                                        title="Copiar"></i>
                                                    <?php endif; ?>
                                                </td>
                                                <td>R$ <?= number_format($conta['saldo'], 2, ',', '.') ?></td>
                                                <td>
                                                    <?php if ($conta['statusaff'] == 1): ?>
                                                        <span class="badge bg-success">Ativo</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Inativo</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= date('d/m/Y H:i', strtotime($conta['data_registro'])) ?></td>
                                                <td>
                                                    <button class="btn btn-sm btn-danger" 
                                                        onclick="deletarConta(<?= $conta['id'] ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            
            <?php include 'partials/endbar.php' ?>
            <?php include 'partials/footer.php' ?>
        </div>
    </div>

    <?php include 'partials/vendorjs.php' ?>
    <script src="assets/js/app.js"></script>

    <script>
        function notificarDemo(type, message) { if (typeof window.showToast === "function") { window.showToast(type, message); } else { alert(message); } }

        function copiarTexto(texto) {
            navigator.clipboard.writeText(texto).then(() => {
                notificarDemo('success', 'Copiado: ' + texto);
            }).catch(() => {
                notificarDemo('error', 'Erro ao copiar');
            });
        }

        function exportarContas() {
            const contas = <?= json_encode($resultado['contas'] ?? []) ?>;
            let texto = "CONTAS DEMO - IGAMEWIN\n\n";
            
            contas.forEach((conta, index) => {
                texto += `Conta ${index + 1}:\n`;
                texto += `Telefone: ${conta.username}\n`;
                texto += `Senha: ${conta.password}\n`;
                texto += `Saldo: R$ ${conta.saldo}\n`;
                texto += `\niGameWin: ${conta.igamewin_status}\n`;
                if (conta.game_url_igamewin) {
                    texto += `Link Sweet Kingdom: ${conta.game_url_igamewin}\n`;
                }
                texto += '\n';
            });
            
            const blob = new Blob([texto], { type: 'text/plain' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'contas_demo_' + new Date().getTime() + '.txt';
            a.click();
            window.URL.revokeObjectURL(url);
            
            notificarDemo('success', 'Arquivo baixado!');
        }

        function abrirJogoConta(username, saldo, token) {
            notificarDemo('info', 'Abrindo jogo...');
        }

        function deletarConta(id) {
            if (confirm('Deseja realmente deletar esta conta demo?')) {
                fetch('ajax/deletar_conta_demo.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'id=' + id + '&_csrf=' + encodeURIComponent(<?= json_encode($csrf->getToken()) ?>)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        notificarDemo('success', 'Conta deletada!');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        notificarDemo('error', 'Erro ao deletar conta');
                    }
                });
            }
        }
    </script>

    <?php if ($toastType && $toastMessage): ?>
        <script>
            notificarDemo('<?= $toastType ?>', '<?= $toastMessage ?>');
        </script>
    <?php endif; ?>

</body>
</html>
