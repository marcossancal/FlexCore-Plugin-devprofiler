<?php
/**
 * DevProfiler — Painel principal
 * Rota: GET /painel/devprofiler
 * Variáveis: $requests (array), $stats (array), $topUris (array)
 */

$active_page = 'devprofiler';
partial('layout/header', ['title' => 'DevProfiler']);

// ── Helpers de formatação ─────────────────────────────────────────────
$fmtMs = fn($ms) => $ms >= 1000
    ? number_format($ms / 1000, 2) . ' s'
    : number_format($ms, 1) . ' ms';

$fmtMem = fn($bytes) => $bytes > 0
    ? number_format($bytes / 1048576, 1) . ' MB'
    : '—';

$badgeMs = function($ms) {
    if ($ms >= 500) return 'badge-red';
    if ($ms >= 150) return 'badge-yellow';
    return 'badge-green';
};
?>

<style>
/* ── DevProfiler local styles ─────────────────────────────────────── */
.dp-grid-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 14px;
    margin-bottom: 28px;
}
.dp-stat {
    background: var(--sf);
    border: 1px solid var(--bd);
    border-radius: 12px;
    padding: 18px 20px;
    text-align: center;
}
.dp-stat .value {
    font-size: 1.6rem;
    font-weight: 700;
    color: var(--tx);
    line-height: 1.2;
}
.dp-stat .label {
    font-size: .75rem;
    color: var(--mt);
    margin-top: 4px;
}
.dp-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.dp-table th {
    text-align: left;
    padding: 8px 12px;
    border-bottom: 1px solid var(--bd2);
    color: var(--mt);
    font-weight: 600;
    font-size: .75rem;
    text-transform: uppercase;
    letter-spacing: .04em;
}
.dp-table td {
    padding: 9px 12px;
    border-bottom: 1px solid var(--bd);
    color: var(--tx);
    vertical-align: middle;
}
.dp-table tr:hover td { background: var(--sf2); }
.dp-table .uri { font-family: monospace; font-size: .8rem; max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.badge-green  { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size:.75rem; font-weight:600; background:var(--gn-bg); color:var(--gn); }
.badge-yellow { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size:.75rem; font-weight:600; background:var(--am-bg); color:var(--am); }
.badge-red    { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size:.75rem; font-weight:600; background:var(--rd-bg); color:var(--rd); }
.dp-section-title {
    font-size: .7rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: .08em; color: var(--mt); margin: 28px 0 12px;
}
.dp-card {
    background: var(--sf);
    border: 1px solid var(--bd);
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 28px;
}
.dp-card-header {
    padding: 14px 18px;
    border-bottom: 1px solid var(--bd);
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-weight: 600;
    font-size: .88rem;
}
.dp-empty { text-align:center; padding: 40px; color: var(--mt); font-size: .88rem; }
.btn-danger-sm {
    padding: 6px 14px; border-radius: 8px; font-size: .8rem; font-weight: 600;
    background: var(--rd-bg); color: var(--rd); border: 1px solid var(--rd);
    cursor: pointer;
}
.btn-danger-sm:hover { background: var(--rd); color: #fff; }
</style>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
    <div>
        <h1 class="page-title" style="margin:0">⚡ DevProfiler</h1>
        <p style="color:var(--mt);font-size:.85rem;margin:4px 0 0">Performance de requisições PHP + queries MySQL</p>
    </div>
    <form method="POST" action="<?= admin_url('devprofiler/clear') ?>"
          onsubmit="return confirm('Limpar todo o histórico de profiling?')">
        <button type="submit" class="btn-danger-sm">🗑 Limpar histórico</button>
    </form>
</div>

<?php if (!empty($stats['total_requests']) && $stats['total_requests'] > 0): ?>

<!-- ── Estatísticas gerais ─────────────────────────────────────── -->
<div class="dp-grid-stats">
    <div class="dp-stat">
        <div class="value"><?= number_format((int)$stats['total_requests']) ?></div>
        <div class="label">Requisições registradas</div>
    </div>
    <div class="dp-stat">
        <div class="value"><?= $fmtMs($stats['avg_duration_ms'] ?? 0) ?></div>
        <div class="label">Tempo médio PHP</div>
    </div>
    <div class="dp-stat">
        <div class="value"><?= $fmtMs($stats['max_duration_ms'] ?? 0) ?></div>
        <div class="label">Pior tempo PHP</div>
    </div>
    <div class="dp-stat">
        <div class="value"><?= number_format((float)($stats['avg_query_count'] ?? 0), 1) ?></div>
        <div class="label">Queries por req. (média)</div>
    </div>
    <div class="dp-stat">
        <div class="value"><?= $fmtMs($stats['avg_query_ms'] ?? 0) ?></div>
        <div class="label">Tempo médio em queries</div>
    </div>
    <div class="dp-stat">
        <div class="value" style="color:var(--rd)"><?= number_format((int)($stats['total_slow_queries'] ?? 0)) ?></div>
        <div class="label">Queries lentas (total)</div>
    </div>
    <div class="dp-stat">
        <div class="value"><?= $fmtMem(($stats['avg_memory_mb'] ?? 0) * 1048576) ?></div>
        <div class="label">Memória pico (média)</div>
    </div>
</div>

<!-- ── Top rotas mais lentas ──────────────────────────────────── -->
<?php if (!empty($topUris)): ?>
<div class="dp-section-title">🔥 Rotas mais lentas (média)</div>
<div class="dp-card">
    <table class="dp-table">
        <thead>
            <tr>
                <th>URI</th>
                <th>Acessos</th>
                <th>Tempo médio</th>
                <th>Pior tempo</th>
                <th>Queries lentas</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($topUris as $u): ?>
            <tr>
                <td class="uri" title="<?= h($u['uri']) ?>"><?= h($u['uri']) ?></td>
                <td><?= number_format((int)$u['hits']) ?>×</td>
                <td><span class="<?= $badgeMs($u['avg_ms']) ?>"><?= $fmtMs($u['avg_ms']) ?></span></td>
                <td><span class="<?= $badgeMs($u['max_ms']) ?>"><?= $fmtMs($u['max_ms']) ?></span></td>
                <td>
                    <?php if ($u['slow_queries'] > 0): ?>
                        <span class="badge-red"><?= (int)$u['slow_queries'] ?> lentas</span>
                    <?php else: ?>
                        <span class="badge-green">ok</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- ── Histórico de requisições ───────────────────────────────── -->
<div class="dp-section-title">📋 Últimas 100 requisições</div>
<div class="dp-card">
    <?php if (empty($requests)): ?>
        <div class="dp-empty">Nenhuma requisição registrada ainda.</div>
    <?php else: ?>
    <table class="dp-table">
        <thead>
            <tr>
                <th>#</th>
                <th>URI</th>
                <th>Método</th>
                <th>Tempo PHP</th>
                <th>Queries</th>
                <th>Tempo DB</th>
                <th>Memória</th>
                <th>Quando</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($requests as $r): ?>
            <tr>
                <td style="color:var(--mt);font-size:.75rem"><?= (int)$r['id'] ?></td>
                <td class="uri" title="<?= h($r['uri']) ?>"><?= h($r['uri']) ?></td>
                <td><code><?= h($r['method']) ?></code></td>
                <td><span class="<?= $badgeMs($r['duration_ms']) ?>"><?= $fmtMs($r['duration_ms']) ?></span></td>
                <td><?= (int)$r['query_count'] ?>
                    <?php if ($r['slow_query_count'] > 0): ?>
                        <span class="badge-red" style="font-size:.68rem"><?= (int)$r['slow_query_count'] ?> lentas</span>
                    <?php endif; ?>
                </td>
                <td><?= $fmtMs($r['query_total_ms']) ?></td>
                <td><?= $fmtMem($r['memory_peak_bytes']) ?></td>
                <td style="color:var(--mt);font-size:.75rem"><?= h($r['created_at']) ?></td>
                <td>
                    <a href="<?= admin_url('devprofiler/request/' . $r['id']) ?>"
                       style="font-size:.78rem;color:var(--ac)">ver queries →</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php else: ?>
<!-- Estado vazio -->
<div class="dp-card">
    <div class="dp-empty">
        <div style="font-size:2.5rem;margin-bottom:12px">⚡</div>
        <div style="font-weight:600;margin-bottom:8px">Nenhum dado coletado ainda</div>
        <div style="color:var(--mt)">O profiler está ativo. Navegue pelo painel e volte aqui para ver os dados.</div>
    </div>
</div>
<?php endif; ?>

<?php partial('layout/footer'); ?>
