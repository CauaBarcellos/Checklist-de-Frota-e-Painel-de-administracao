<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// ---------- Números resumidos ----------
$totalFinalizados = (int) $pdo->query("SELECT COUNT(*) FROM checklists WHERE status_preenchimento = 'finalizado'")->fetchColumn();
$totalMes = (int) $pdo->query("SELECT COUNT(*) FROM checklists WHERE status_preenchimento = 'finalizado' AND MONTH(data_checklist) = MONTH(CURDATE()) AND YEAR(data_checklist) = YEAR(CURDATE())")->fetchColumn();
$emAndamento = (int) $pdo->query("SELECT COUNT(*) FROM checklists WHERE status_preenchimento = 'aberto'")->fetchColumn();
$mediaConformidade = $pdo->query("SELECT AVG(percentual_conformidade) FROM checklists WHERE status_preenchimento = 'finalizado'")->fetchColumn();
$mediaConformidade = $mediaConformidade !== null ? round((float) $mediaConformidade, 1) : null;
$totalVeiculos = (int) $pdo->query("SELECT COUNT(*) FROM veiculos")->fetchColumn();
$totalFuncionarios = (int) $pdo->query("SELECT COUNT(*) FROM usuarios_checklist WHERE ativo = 1")->fetchColumn();
$totalNaoConforme = (int) $pdo->query("SELECT COUNT(*) FROM checklists WHERE status_preenchimento = 'finalizado' AND status_geral = 'Não Conforme'")->fetchColumn();

// Veículos cujo checklist finalizado mais recente ficou como "Atenção"
$totalVeiculosAtencao = (int) $pdo->query("
    SELECT COUNT(*) FROM (
        SELECT c1.status_geral
        FROM checklists c1
        INNER JOIN (
            SELECT placa_texto, MAX(criado_em) AS max_criado
            FROM checklists
            WHERE status_preenchimento = 'finalizado'
            GROUP BY placa_texto
        ) ultimo ON ultimo.placa_texto = c1.placa_texto AND ultimo.max_criado = c1.criado_em
    ) mais_recentes
    WHERE status_geral = 'Atenção'
")->fetchColumn();

// ---------- Atividade recente ----------
$recentes = $pdo->query("SELECT motorista_texto, placa_texto, data_checklist, status_geral, status_preenchimento, criado_em
                          FROM checklists ORDER BY criado_em DESC LIMIT 6")->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Painel administrativo</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  body{background:#f4f6f7;}
  .admin-wrap{max-width:1200px;margin:30px auto;padding:0 16px;}

  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.35rem;color:#1f2d31;}
  .top-bar nav{display:flex;align-items:center;gap:6px;flex-wrap:wrap;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;transition:background .15s;}
  .top-bar nav a:hover{background:#eaf3f4;}
  .top-bar .user-info{font-size:0.9rem;color:#5c6a70;margin-left:6px;padding-left:14px;border-left:1px solid #e2e8ea;}
  .top-bar nav a.sair-link{color:#a12727;}
  .top-bar nav a.sair-link:hover{background:#fbe9e9;}

  .boas-vindas{margin:0 0 22px;font-size:0.95rem;color:#5c6a70;}
  .boas-vindas strong{color:#1f2d31;}

  .stats-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(170px, 1fr));gap:14px;margin-bottom:32px;}
  .stat-card{background:#fff;border-radius:12px;padding:18px 20px;box-shadow:0 1px 4px rgba(0,0,0,0.07);border-left:5px solid var(--cor);}
  .stat-card .stat-num{font-size:1.8rem;font-weight:800;color:#1f2d31;line-height:1;}
  .stat-card .stat-lbl{font-size:0.8rem;color:#5c6a70;margin-top:6px;}

  .secao-titulo{font-size:1rem;font-weight:700;color:#1f2d31;margin:0 0 14px;}

  .links-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(230px, 1fr));gap:16px;margin-bottom:34px;}
  .link-card{
    display:flex;gap:14px;align-items:flex-start;background:#fff;border-radius:12px;padding:18px;
    box-shadow:0 1px 4px rgba(0,0,0,0.07);text-decoration:none;transition:transform .15s, box-shadow .15s;
  }
  .link-card:hover{transform:translateY(-3px);box-shadow:0 6px 16px rgba(0,0,0,0.1);}
  .link-icone{
    width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;
    font-size:1.3rem;flex-shrink:0;background:var(--bg);color:var(--fg);
  }
  .link-titulo{font-weight:700;color:#1f2d31;font-size:0.95rem;margin-bottom:3px;}
  .link-desc{font-size:0.8rem;color:#5c6a70;line-height:1.4;}

  .atividade-card{background:#fff;border-radius:12px;box-shadow:0 1px 4px rgba(0,0,0,0.07);overflow:hidden;}
  .atividade-item{display:flex;justify-content:space-between;align-items:center;padding:13px 20px;border-bottom:1px solid #eef2f3;font-size:0.85rem;}
  .atividade-item:last-child{border-bottom:none;}
  .atividade-placa{font-weight:700;color:#1f2d31;}
  .atividade-meta{color:#8a9aa0;font-size:0.78rem;}
  .badge{display:inline-block;padding:3px 11px;border-radius:12px;font-size:0.74rem;font-weight:700;}
  .badge-conforme{background:#e1f3e6;color:#1e7a3b;}
  .badge-atencao{background:#fdf1d6;color:#8a6100;}
  .badge-nc{background:#fbe1e1;color:#a12727;}
  .badge-andamento{background:#e6ecfd;color:#2b4bb0;}
  .ver-todos{display:block;text-align:center;padding:12px;font-size:0.85rem;font-weight:600;color:#2f6f76;text-decoration:none;background:#fafcfc;}
  .ver-todos:hover{background:#eef5f6;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Painel administrativo</h1>
    <nav>
      <span class="user-info">Olá, <?= htmlspecialchars($_SESSION['admin_nome']) ?></span>
      <a href="../logout.php" class="sair-link">Sair</a>
    </nav>
  </div>

  <p class="boas-vindas">Bem-vindo(a), <strong><?= htmlspecialchars($_SESSION['admin_nome']) ?></strong>. Aqui está um resumo da operação hoje.</p>

  <div class="stats-grid">
    <div class="stat-card" style="--cor:#2f6f76;">
      <div class="stat-num"><?= $totalFinalizados ?></div>
      <div class="stat-lbl">Checklists finalizados</div>
    </div>
    <div class="stat-card" style="--cor:#3a8f6f;">
      <div class="stat-num"><?= $totalMes ?></div>
      <div class="stat-lbl">Neste mês</div>
    </div>
    <div class="stat-card" style="--cor:#2b4bb0;">
      <div class="stat-num"><?= $emAndamento ?></div>
      <div class="stat-lbl">Em andamento (saída)</div>
    </div>
    <div class="stat-card" style="--cor:<?= $totalNaoConforme > 0 ? '#a12727' : '#2f6f76' ?>;">
      <div class="stat-num"><?= $totalNaoConforme ?></div>
      <div class="stat-lbl">Não conformes</div>
    </div>
    <div class="stat-card" style="--cor:<?= $totalVeiculosAtencao > 0 ? '#8a6100' : '#2f6f76' ?>;">
      <div class="stat-num"><?= $totalVeiculosAtencao ?></div>
      <div class="stat-lbl">Veículos em atenção</div>
    </div>
    <div class="stat-card" style="--cor:#8a6100;">
      <div class="stat-num"><?= $mediaConformidade !== null ? $mediaConformidade . '%' : '—' ?></div>
      <div class="stat-lbl">Conformidade média</div>
    </div>
    <div class="stat-card" style="--cor:#5c6a70;">
      <div class="stat-num"><?= $totalVeiculos ?></div>
      <div class="stat-lbl">Veículos cadastrados</div>
    </div>
    <div class="stat-card" style="--cor:#6b2ba1;">
      <div class="stat-num"><?= $totalFuncionarios ?></div>
      <div class="stat-lbl">Funcionários ativos</div>
    </div>
  </div>

  <div class="secao-titulo">Acesso rápido</div>
  <div class="links-grid">
    <a class="link-card" href="situacao_frota.php">
      <div class="link-icone" style="--bg:#e1f3e6;--fg:#1e7a3b;">🚚</div>
      <div>
        <div class="link-titulo">Situação da frota</div>
        <div class="link-desc">Status mais recente de cada caminhão, num só lugar.</div>
      </div>
    </a>
    <a class="link-card" href="comparativo.php">
      <div class="link-icone" style="--bg:#e6ecfd;--fg:#2b4bb0;">📊</div>
      <div>
        <div class="link-titulo">Comparativo</div>
        <div class="link-desc">Compare a última chegada de todos os veículos lado a lado.</div>
      </div>
    </a>
    <a class="link-card" href="revisoes.php">
      <div class="link-icone" style="--bg:#fdf1d6;--fg:#8a6100;">🔧</div>
      <div>
        <div class="link-titulo">Revisões dos veículos</div>
        <div class="link-desc">Histórico de manutenção e próxima revisão recomendada.</div>
      </div>
    </a>
    <a class="link-card" href="documentos.php">
      <div class="link-icone" style="--bg:#fbe1e1;--fg:#a12727;">📄</div>
      <div>
        <div class="link-titulo">Documentos dos veículos</div>
        <div class="link-desc">Validade de CRLV, licenciamento e outros, com alerta de vencimento.</div>
      </div>
    </a>
    <a class="link-card" href="usuarios_checklist.php">
      <div class="link-icone" style="--bg:#f3e6fd;--fg:#6b2ba1;">👤</div>
      <div>
        <div class="link-titulo">Usuários do checklist</div>
        <div class="link-desc">Crie e gerencie os funcionários que preenchem o checklist.</div>
      </div>
    </a>
    <a class="link-card" href="log.php">
      <div class="link-icone" style="--bg:#e6ecfd;--fg:#2b4bb0;">🕵️</div>
      <div>
        <div class="link-titulo">Log de auditoria</div>
        <div class="link-desc">Histórico de logins, edições e ações de todos os usuários.</div>
      </div>
    </a>
    <a class="link-card" href="ranking_motoristas.php">
      <div class="link-icone" style="--bg:#fdf1d6;--fg:#8a6100;">🏆</div>
      <div>
        <div class="link-titulo">Ranking de motoristas</div>
        <div class="link-desc">Quem mais preencheu checklist no mês, com filtro por período.</div>
      </div>
    </a>
  </div>

  <div class="secao-titulo">Atividade recente</div>
  <div class="atividade-card">
    <?php foreach ($recentes as $r): ?>
      <?php
        if ($r['status_preenchimento'] === 'aberto') {
            $badgeClasse = 'badge-andamento';
            $badgeTexto  = 'Em andamento';
        } else {
            $badgeClasse = $r['status_geral'] === 'Conforme' ? 'badge-conforme' : ($r['status_geral'] === 'Atenção' ? 'badge-atencao' : 'badge-nc');
            $badgeTexto  = $r['status_geral'];
        }
      ?>
      <div class="atividade-item">
        <div>
          <span class="atividade-placa"><?= htmlspecialchars($r['placa_texto']) ?></span>
          — <?= htmlspecialchars($r['motorista_texto']) ?>
          <div class="atividade-meta"><?= htmlspecialchars($r['data_checklist']) ?></div>
        </div>
        <span class="badge <?= $badgeClasse ?>"><?= htmlspecialchars($badgeTexto) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!$recentes): ?>
      <div class="atividade-item">Nenhuma atividade registrada ainda.</div>
    <?php endif; ?>
  </div>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
