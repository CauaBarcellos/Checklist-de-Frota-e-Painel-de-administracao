<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Mês selecionado (padrão: mês atual). Formato esperado: YYYY-MM.
$mesSelecionado = $_GET['mes'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $mesSelecionado)) {
    $mesSelecionado = date('Y-m');
}
[$anoRef, $mesRef] = explode('-', $mesSelecionado);

$stmt = $pdo->prepare("
    SELECT motorista_texto,
           COUNT(*) AS total_checklists,
           SUM(CASE WHEN status_geral = 'Conforme' THEN 1 ELSE 0 END) AS total_conforme,
           SUM(CASE WHEN status_geral = 'Atenção' THEN 1 ELSE 0 END) AS total_atencao,
           SUM(CASE WHEN status_geral = 'Não Conforme' THEN 1 ELSE 0 END) AS total_nc
    FROM checklists
    WHERE status_preenchimento = 'finalizado'
      AND MONTH(data_checklist) = ?
      AND YEAR(data_checklist) = ?
      AND motorista_texto IS NOT NULL AND motorista_texto <> ''
    GROUP BY motorista_texto
    ORDER BY total_checklists DESC, motorista_texto ASC
");
$stmt->execute([(int) $mesRef, (int) $anoRef]);
$ranking = $stmt->fetchAll();

$totalGeral = array_sum(array_column($ranking, 'total_checklists'));

// Nome do mês por extenso, em português
$nomesMeses = [1=>'Janeiro',2=>'Fevereiro',3=>'Março',4=>'Abril',5=>'Maio',6=>'Junho',7=>'Julho',8=>'Agosto',9=>'Setembro',10=>'Outubro',11=>'Novembro',12=>'Dezembro'];
$mesExtenso = $nomesMeses[(int) $mesRef] . ' de ' . $anoRef;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ranking de motoristas</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  body{background:#f4f6f7;}
  .admin-wrap{max-width:900px;margin:30px auto;padding:0 16px;}
  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.25rem;color:#1f2d31;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;}
  .top-bar nav a:hover{background:#eaf3f4;}

  .filtro-mes{display:flex;align-items:center;gap:10px;background:#fff;padding:14px 20px;border-radius:10px;margin-bottom:22px;box-shadow:0 1px 4px rgba(0,0,0,0.07);}
  .filtro-mes label{font-size:0.85rem;font-weight:600;color:#5c6a70;}
  .filtro-mes input[type=month]{padding:7px 10px;border:1px solid #d7dfe1;border-radius:6px;font-size:0.88rem;font-family:inherit;}
  .filtro-mes button{padding:8px 16px;border-radius:6px;border:none;background:#2f6f76;color:#fff;font-weight:600;font-size:0.85rem;cursor:pointer;}

  .card{background:#fff;border-radius:12px;box-shadow:0 1px 4px rgba(0,0,0,0.07);overflow:hidden;margin-bottom:20px;}
  .card-header{padding:16px 20px;border-bottom:1px solid #eef2f3;background:#fafcfc;}
  .card-header h2{margin:0;font-size:1rem;color:#1f2d31;}
  .card-header span{font-size:0.8rem;color:#8a9aa0;}

  .rank-item{display:flex;align-items:center;gap:16px;padding:14px 20px;border-bottom:1px solid #eef2f3;}
  .rank-item:last-child{border-bottom:none;}
  .rank-pos{
    width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;
    font-weight:800;font-size:0.9rem;flex-shrink:0;background:#eef2f3;color:#5c6a70;
  }
  .rank-pos.top1{background:#fdf1d6;color:#8a6100;}
  .rank-pos.top2{background:#eef2f3;color:#3a4a4f;}
  .rank-pos.top3{background:#fbe8db;color:#a15c27;}
  .rank-nome{flex:1;font-weight:700;color:#1f2d31;font-size:0.92rem;}
  .rank-badges{display:flex;gap:6px;font-size:0.72rem;}
  .rank-badges span{padding:2px 8px;border-radius:10px;font-weight:700;}
  .b-ok{background:#e1f3e6;color:#1e7a3b;}
  .b-atencao{background:#fdf1d6;color:#8a6100;}
  .b-nc{background:#fbe1e1;color:#a12727;}
  .rank-total{font-weight:800;font-size:1.15rem;color:#2f6f76;min-width:70px;text-align:right;}
  .rank-total small{display:block;font-size:0.68rem;font-weight:600;color:#8a9aa0;}

  .barra-bg{background:#eef2f3;border-radius:4px;height:6px;margin-top:6px;overflow:hidden;}
  .barra-fill{background:#2f6f76;height:100%;}

  .vazio{padding:40px 20px;text-align:center;color:#8a9aa0;font-size:0.9rem;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>🏆 Ranking de motoristas</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <form class="filtro-mes" method="GET">
    <label for="mes">Mês:</label>
    <input type="month" id="mes" name="mes" value="<?= htmlspecialchars($mesSelecionado) ?>">
    <button type="submit">Filtrar</button>
  </form>

  <div class="card">
    <div class="card-header">
      <h2>Checklists finalizados em <?= htmlspecialchars($mesExtenso) ?></h2>
      <span><?= $totalGeral ?> checklist<?= $totalGeral !== 1 ? 's' : '' ?> no total · <?= count($ranking) ?> motorista<?= count($ranking) !== 1 ? 's' : '' ?></span>
    </div>

    <?php if (!$ranking): ?>
      <div class="vazio">Nenhum checklist finalizado nesse mês ainda.</div>
    <?php else: ?>
      <?php
        $maior = $ranking[0]['total_checklists'];
        foreach ($ranking as $i => $m):
          $pos = $i + 1;
          $classePos = $pos === 1 ? 'top1' : ($pos === 2 ? 'top2' : ($pos === 3 ? 'top3' : ''));
          $pct = $maior > 0 ? round(($m['total_checklists'] / $maior) * 100) : 0;
      ?>
        <div class="rank-item">
          <div class="rank-pos <?= $classePos ?>"><?= $pos ?></div>
          <div style="flex:1;">
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <span class="rank-nome"><?= htmlspecialchars($m['motorista_texto']) ?></span>
            </div>
            <div class="barra-bg"><div class="barra-fill" style="width:<?= $pct ?>%;"></div></div>
            <div class="rank-badges" style="margin-top:6px;">
              <span class="b-ok"><?= (int) $m['total_conforme'] ?> conforme</span>
              <?php if ($m['total_atencao'] > 0): ?><span class="b-atencao"><?= (int) $m['total_atencao'] ?> atenção</span><?php endif; ?>
              <?php if ($m['total_nc'] > 0): ?><span class="b-nc"><?= (int) $m['total_nc'] ?> não conf.</span><?php endif; ?>
            </div>
          </div>
          <div class="rank-total"><?= (int) $m['total_checklists'] ?><small>checklists</small></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
