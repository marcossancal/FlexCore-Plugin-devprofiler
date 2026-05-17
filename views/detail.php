<?php
/**
 * DevProfiler — Detalhe de uma requisição
 * Rota: GET /painel/devprofiler/request/{id}
 * Variáveis: $request (array), $queries (array)
 */

$active_page = 'devprofiler';
partial('layout/header', ['title' => 'DevProfiler — Detalhe']);

$fmtMs = fn($ms) => $ms >= 1000
    ? number_format($ms / 1000, 3) . ' s'
    : number_format($ms, 3) . ' ms';

$fmtMem = fn($bytes) => $bytes > 0
    ? number_format($bytes / 1048576, 2) . ' MB'
    : '—';
?>

<style>
.dp-query-card {
    background: var(--sf);
    border: 1px solid var(--bd);
    border-radius: 10px;
    margin-bottom: 10px;
    overflow: hidden;
}
.dp-query-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 16px;
    cursor: pointer;
    user-select: none;
}
.dp-query-header:hover { background: var(--sf2); }
.dp-query-sql {
    display: none;
    padding: 12px 16px;
    border-top: 1px solid var(--bd);
    background: var(--sf3);
}
.dp-query-sql pre {
    margin: 0;
    font-size: .78rem;
    white-space: pre-wrap;
    word-break: break-all;
    color: var(--tx);
    font-family: 'Courier New', monospace;
    line-height: 1.5;
}
.dp-query-card.open .dp-query-sql { display: block; }
.dp-meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
    margin-bottom: 24px;
}
.dp-meta-item {
    background: var(--sf);
    border: 1px solid var(--bd);
    border-radius: 10px;
    padding: 14px 16px;
}
.dp-meta-item .v { font-size: 1.2rem; font-weight: 700; color: var(--tx); }
.dp-meta-item .l { font-size: .72rem; color: var(--mt); margin-top: 2px; }
.badge-green  { display:inline-block;padding:2px 8px;border-radius:20px;font-size:.75rem;font-weight:600;background:var(--gn-bg);color:var(--gn); }
.badge-yellow { display:inline-block;padding:2px 8px;border-radius:20px;font-size:.75rem;font-weight:600;background:var(--am-bg);color:var(--am); }
.badge-red    { display:inline-block;padding:2px 8px;border-radius:20px;font-size:.75rem;font-weight:600;background:var(--rd-bg);color:var(--rd); }
.dp-bar { height: 6px; border-radius: 3px; background: var(--bd); margin-top: 6px; }
.dp-bar-fill { height: 100%; border-radius: 3px; background: var(--ac); }
</style>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:20px">
    <a href="<?= admin_url('devprofiler') ?>" style="color:var(--mt);font-size:.85rem">← Voltar</a>
    <h1 class="page-title" style="margin:0">⚡ Detalhe da Requisição #<?= (int)$request['id'] ?></h1>
</div>

<!-- Metadados da requisição -->
<div class="dp-meta-grid">
    <div class="dp-meta-item">
        <div class="v"><?= h($request['method']) ?></div>
        <div class="l">Método HTTP</div>
    </div>
    <div class="dp-meta-item" style="grid-column: span 2">
        <div class="v" style="font-size:.88rem;font-family:monospace;word-break:break-all"><?= h($request['uri']) ?></div>
        <div class="l">URI</div>
    </div>
    <div class="dp-meta-item">
        <div class="v">
            <?php
            $ms = (float)$request['duration_ms'];
            $cls = $ms >= 500 ? 'badge-red' : ($ms >= 150 ? 'badge-yellow' : 'badge-green');
            ?>
            <span class="<?= $cls ?>"><?= $fmtMs($ms) ?></span>
        </div>
        <div class="l">Tempo total PHP</div>
    </div>
    <div class="dp-meta-item">
        <div class="v"><?= (int)$request['query_count'] ?></div>
        <div class="l">Total de queries</div>
    </div>
    <div class="dp-meta-item">
        <div class="v"><?= $fmtMs($request['query_total_ms']) ?></div>
        <div class="l">Tempo total em DB</div>
    </div>
    <div class="dp-meta-item">
        <?php if ($request['slow_query_count'] > 0): ?>
            <div class="v" style="color:var(--rd)"><?= (int)$request['slow_query_count'] ?></div>
        <?php else: ?>
            <div class="v" style="color:var(--gn)">0</div>
        <?php endif; ?>
        <div class="l">Queries lentas</div>
    </div>
    <div class="dp-meta-item">
        <div class="v"><?= $fmtMem($request['memory_peak_bytes']) ?></div>
        <div class="l">Memória pico</div>
    </div>
    <div class="dp-meta-item">
        <div class="v" style="font-size:.85rem"><?= h($request['created_at']) ?></div>
        <div class="l">Registrado em</div>
    </div>
</div>

<!-- Lista de queries -->
<div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--mt);margin-bottom:12px">
    Queries executadas (ordenadas por duração)
</div>

<?php if (empty($queries)): ?>
    <div style="text-align:center;padding:32px;color:var(--mt)">Nenhuma query capturada para esta requisição.</div>
<?php else:
    // Maior duração para a barra de proporção
    $maxMs = max(array_column($queries, 'duration_ms')) ?: 1;
    foreach ($queries as $i => $q):
        $pct = round(($q['duration_ms'] / $maxMs) * 100);
        $isSlow = (bool)$q['is_slow'];
?>
<div class="dp-query-card" id="qcard-<?= $i ?>">
    <div class="dp-query-header" onclick="toggleQuery(<?= $i ?>)">
        <span style="color:var(--mt);font-size:.72rem;min-width:24px">#<?= $i+1 ?></span>
        <?php if ($isSlow): ?>
            <span class="badge-red">🐢 lenta</span>
        <?php else: ?>
            <span class="badge-green">rápida</span>
        <?php endif; ?>
        <span style="font-family:monospace;font-size:.78rem;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--tx)">
            <?= h(mb_substr($q['sql_preview'], 0, 120)) ?>
        </span>
        <span style="font-size:.8rem;font-weight:700;color:<?= $isSlow ? 'var(--rd)' : 'var(--gn)' ?>;white-space:nowrap">
            <?= $fmtMs($q['duration_ms']) ?>
        </span>
        <span style="color:var(--mt);font-size:.75rem">▾</span>
    </div>
    <!-- Barra proporcional -->
    <div class="dp-bar" style="margin: 0 16px 0; border-radius:0">
        <div class="dp-bar-fill" style="width:<?= $pct ?>%;background:<?= $isSlow ? 'var(--rd)' : 'var(--ac)' ?>"></div>
    </div>
    <div class="dp-query-sql" id="qsql-<?= $i ?>">
        <pre><?= h($q['sql_preview']) ?></pre>
    </div>
</div>
<?php endforeach; endif; ?>

<script>
function toggleQuery(i) {
    const card = document.getElementById('qcard-' + i);
    card.classList.toggle('open');
}
</script>

<?php partial('layout/footer'); ?>
