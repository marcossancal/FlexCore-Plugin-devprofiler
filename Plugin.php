<?php

namespace Devprofiler;

use FlexCore\Core\Hooks\Hooks;

/**
 * DevProfiler v4
 *
 * CORREÇÃO: ProfilingPDO e ProfilingStatement não estendem mais PDO/PDOStatement.
 * Estender essas classes sem chamar parent::__construct() é inválido em PHP 8+
 * e causa erros de assinatura incompatível.
 *
 * NOVA ESTRATÉGIA para o wrapper:
 *   Em vez de substituir o objeto PDO, substituímos o comportamento internamente
 *   usando __call() (magic method) em uma classe wrapper pura sem herança.
 *   O Reflection ainda troca o singleton, mas o tipo aceito pelo DB::get() é
 *   qualquer objeto com a interface PDO — e o PHP não verifica tipo estático
 *   na propriedade privada, só em type hints de parâmetro.
 *
 *   Para PDOStatement, a abordagem muda: em vez de um wrapper de objeto,
 *   usamos um callback registrado no prepare() que mede o execute() real.
 */
class Plugin implements \FlexCore\Modules\Plugins\PluginInterface

{
    private static float  $startTime = 0.0;
    private static array  $queries   = [];
    private static bool   $hooked    = false;
    private static ?array $cfg       = null;

    // ─────────────────────────────────────────────────────────────────

    public function manifest(): \FlexCore\Modules\Plugins\PluginManifest
    {
        return \FlexCore\Modules\Plugins\PluginManifest::fromJson(__DIR__ . '/plugin.json');
    }

    // ─────────────────────────────────────────────────────────────────
    // boot()
    // ─────────────────────────────────────────────────────────────────

    public function boot(): void
    {

        try {
            $cfg = $this->settings();
        } catch (\Throwable $e) {
            error_log('[DevProfiler] boot: settings falhou — ' . $e->getMessage());
            return;
        }

        if (($cfg['enabled'] ?? 'yes') === 'no') {
            return;
        }

        self::$startTime = microtime(true);

        // Instala interceptação de queries
        $this->installQueryInterceptor();

        // Registra o hook do painel flutuante
        Hooks::filter('layout.footer_scripts', function (string $html): string {
            try {
                return $html . $this->buildPanelOutput();
            } catch (\Throwable $e) {
                error_log('[DevProfiler] buildPanelOutput falhou: ' . $e->getMessage());
                return $html;
            }
        });
    }

    // ─────────────────────────────────────────────────────────────────
    // Interceptação de queries via monkey-patch no singleton PDO
    //
    // Em vez de substituir o objeto PDO (que exigiria herança problemática),
    // usamos um PDO wrapper que delega tudo via __call() e sobrescreve só
    // prepare() e exec() para medir. O tipo real é PDOWrapper — o PHP não
    // rejeita isso ao atribuir via Reflection na propriedade privada $pdo.
    // ─────────────────────────────────────────────────────────────────

    private function installQueryInterceptor(): void
    {

        if (self::$hooked) return;

        try {
            $original = \DB::get(); // PDO real já conectado
            $wrapper = PDOWrapper::wrap($original);
            // Injeta o wrapper no lugar do singleton privado
            $ref  = new \ReflectionClass(\FlexCore\Lib\DB::class);
            $prop = $ref->getProperty('pdo');
            $prop->setAccessible(true);
            $prop->setValue(null, $wrapper);

            self::$hooked = true;

        } catch (\Throwable $e) {
            die('[DevProfiler] erro: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
            error_log('[DevProfiler] installQueryInterceptor falhou: ' . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────
    // Chamado pelo PDOWrapper a cada query executada
    // ─────────────────────────────────────────────────────────────────

    public static function recordQuery(string $sql, float $ms): void
    {
        self::$queries[] = ['sql' => $sql, 'duration_ms' => $ms];
    }

    // ─────────────────────────────────────────────────────────────────
    // Monta o HTML/CSS/JS do painel flutuante
    // ─────────────────────────────────────────────────────────────────

    private function buildPanelOutput(): string
    {
        $cfg      = $this->settings();
        $slowMs   = (int) ($cfg['slow_query_ms'] ?? 100);
        $position = $cfg['position'] ?? 'bottom-right';

        $elapsed  = round((microtime(true) - self::$startTime) * 1000, 2);
        $queries  = self::$queries;
        $totalQ   = count($queries);
        $totalQMs = round(array_sum(array_column($queries, 'duration_ms')), 2);
        $slowN    = count(array_filter($queries, fn($q) => $q['duration_ms'] >= $slowMs));
        $memMb    = round(memory_get_peak_usage(true) / 1048576, 2);

        $queriesJson = json_encode(
            array_values(array_map(fn($q) => [
                'sql'  => mb_substr($q['sql'], 0, 600),
                'ms'   => round($q['duration_ms'], 3),
                'slow' => $q['duration_ms'] >= $slowMs,
            ], $queries)),
            JSON_UNESCAPED_UNICODE
        );

        $dataJson = json_encode([
            'php_ms'   => $elapsed,
            'query_ms' => $totalQMs,
            'query_n'  => $totalQ,
            'slow_n'   => $slowN,
            'slow_ms'  => $slowMs,
            'mem_mb'   => $memMb,
            'position' => $position,
        ], JSON_UNESCAPED_UNICODE);

        // Injeta queries separado para evitar double-encode
        $dataJson = rtrim($dataJson, '}') . ',"queries":' . $queriesJson . '}';

        ob_start(); ?>
<!-- DevProfiler v4 -->
<style>
#dp-wrap{position:fixed;z-index:99999;font-family:system-ui,sans-serif;font-size:13px;
--gn:#22c55e;--am:#fbbf24;--rd:#f87171;--ac:#4f7ef8;
--bg:#0f1421;--bd:rgba(255,255,255,.10);--tx:#e8edf5;--mt:#6b7a99;
--shd:0 8px 32px rgba(0,0,0,.6);}
#dp-wrap.pos-bottom-right{bottom:20px;right:20px;}
#dp-wrap.pos-bottom-left{bottom:20px;left:20px;}
#dp-wrap.pos-top-right{top:20px;right:20px;}
#dp-wrap.pos-top-left{top:20px;left:20px;}
#dp-pill{display:flex;align-items:center;gap:8px;background:var(--bg);border:1px solid var(--bd);
border-radius:999px;padding:7px 14px 7px 10px;cursor:pointer;box-shadow:var(--shd);
color:var(--tx);user-select:none;transition:transform .15s;white-space:nowrap;}
#dp-pill:hover{transform:translateY(-2px);}
.dp-t{font-weight:700;}
.dp-q{color:var(--mt);font-size:11px;}
#dp-pill.gn .dp-t{color:var(--gn);}
#dp-pill.am .dp-t{color:var(--am);}
#dp-pill.rd .dp-t{color:var(--rd);}
#dp-panel{display:none;width:380px;max-height:560px;background:var(--bg);
border:1px solid var(--bd);border-radius:14px;box-shadow:var(--shd);
overflow:hidden;flex-direction:column;}
#dp-panel.open{display:flex;}
#dp-hdr{display:flex;align-items:center;justify-content:space-between;
padding:11px 16px;border-bottom:1px solid var(--bd);flex-shrink:0;}
#dp-hdr-t{font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--mt);}
#dp-hdr button{background:none;border:none;color:var(--mt);font-size:16px;cursor:pointer;padding:0;line-height:1;}
#dp-hdr button:hover{color:var(--tx);}
#dp-stats{display:grid;grid-template-columns:1fr 1fr 1fr;border-bottom:1px solid var(--bd);flex-shrink:0;}
.dp-s{padding:12px 14px;text-align:center;border-right:1px solid var(--bd);}
.dp-s:last-child{border-right:none;}
.dp-s .v{font-size:17px;font-weight:700;color:var(--tx);}
.dp-s .l{font-size:10px;color:var(--mt);margin-top:2px;text-transform:uppercase;letter-spacing:.05em;}
#dp-qs{overflow-y:auto;flex:1;}
#dp-qs::-webkit-scrollbar{width:3px;}
#dp-qs::-webkit-scrollbar-thumb{background:var(--bd);border-radius:2px;}
.dp-qi{border-bottom:1px solid rgba(255,255,255,.04);}
.dp-qi:last-child{border-bottom:none;}
.dp-qi-h{display:flex;align-items:center;gap:8px;padding:7px 14px;cursor:pointer;}
.dp-qi-h:hover{background:rgba(255,255,255,.04);}
.dp-badge{font-size:10px;font-weight:700;border-radius:20px;padding:2px 7px;flex-shrink:0;}
.dp-badge.ok{background:rgba(34,197,94,.12);color:var(--gn);}
.dp-badge.sl{background:rgba(248,113,113,.12);color:var(--rd);}
.dp-qi-sql{flex:1;font-family:monospace;font-size:11px;color:var(--mt);
overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.dp-qi-ms{font-size:11px;font-weight:700;flex-shrink:0;}
.dp-qi-ms.ok{color:var(--gn);}
.dp-qi-ms.sl{color:var(--rd);}
.dp-bar{height:2px;background:rgba(255,255,255,.05);margin:0 14px;}
.dp-bar-f{height:100%;border-radius:1px;}
.dp-qi-body{display:none;padding:0 14px 10px;background:rgba(0,0,0,.2);}
.dp-qi-body.open{display:block;}
.dp-qi-body pre{margin:0;font-family:monospace;font-size:11px;color:var(--tx);
white-space:pre-wrap;word-break:break-all;line-height:1.5;}
#dp-ft{padding:7px 14px;border-top:1px solid var(--bd);font-size:10px;
text-align:center;color:var(--mt);flex-shrink:0;}
</style>

<div id="dp-wrap">
  <div id="dp-pill" onclick="dpOpen()">
    <span style="font-size:15px">⚡</span>
    <span class="dp-t" id="dpt">—</span>
    <span style="color:var(--bd)">·</span>
    <span class="dp-q" id="dpq">—</span>
  </div>
  <div id="dp-panel">
    <div id="dp-hdr">
      <span id="dp-hdr-t">⚡ DevProfiler</span>
      <button onclick="dpClose()" title="Fechar (Esc)">✕</button>
    </div>
    <div id="dp-stats">
      <div class="dp-s"><div class="v" id="dp-v1">—</div><div class="l">PHP</div></div>
      <div class="dp-s"><div class="v" id="dp-v2">—</div><div class="l">DB</div></div>
      <div class="dp-s"><div class="v" id="dp-v3">—</div><div class="l">Memória</div></div>
    </div>
    <div id="dp-qs"></div>
    <div id="dp-ft"></div>
  </div>
</div>

<script>
(function(){
  var d=<?= $dataJson ?>;
  function ms(v){return v>=1000?(v/1000).toFixed(2)+'s':v>=100?v.toFixed(1)+'ms':v.toFixed(2)+'ms';}
  function esc(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

  document.getElementById('dp-wrap').className='pos-'+d.position;

  var pill=document.getElementById('dp-pill');
  pill.classList.add(d.php_ms>=500?'rd':d.php_ms>=150?'am':'gn');
  document.getElementById('dpt').textContent=ms(d.php_ms);
  document.getElementById('dpq').textContent=d.query_n+'q';
  document.getElementById('dp-v1').textContent=ms(d.php_ms);
  document.getElementById('dp-v2').textContent=ms(d.query_ms);
  document.getElementById('dp-v3').textContent=d.mem_mb.toFixed(1)+'MB';

  var ft=document.getElementById('dp-ft');
  ft.innerHTML=d.slow_n>0
    ?'<span style="color:#f87171;font-weight:700">'+d.slow_n+' quer'+(d.slow_n===1?'y lenta':'ies lentas')+' (≥'+d.slow_ms+'ms)</span>'
    :'<span style="color:#22c55e">Sem queries lentas · limiar: '+d.slow_ms+'ms</span>';

  var maxMs=0;
  d.queries.forEach(function(q){if(q.ms>maxMs)maxMs=q.ms;});

  var qs=document.getElementById('dp-qs');
  if(!d.queries.length){
    qs.innerHTML='<div style="padding:20px;text-align:center;color:#6b7a99;font-size:12px">Nenhuma query capturada.</div>';
  } else {
    d.queries.forEach(function(q,i){
      var c=q.slow?'sl':'ok';
      var el=document.createElement('div');
      el.className='dp-qi';
      el.innerHTML=
        '<div class="dp-qi-h" onclick="dpQ('+i+')">'
        +'<span class="dp-badge '+c+'">'+(q.slow?'🐢':'✓')+'</span>'
        +'<span class="dp-qi-sql">'+esc(q.sql.substring(0,80).replace(/\s+/g,' '))+'</span>'
        +'<span class="dp-qi-ms '+c+'">'+ms(q.ms)+'</span>'
        +'</div>'
        +'<div class="dp-bar"><div class="dp-bar-f" style="width:'+Math.round((q.ms/maxMs)*100)+'%;background:'+(q.slow?'#f87171':'#4f7ef8')+'"></div></div>'
        +'<div class="dp-qi-body" id="dpb'+i+'"><pre>'+esc(q.sql)+'</pre></div>';
      qs.appendChild(el);
    });
  }

  window.dpOpen=function(){document.getElementById('dp-pill').style.display='none';document.getElementById('dp-panel').classList.add('open');};
  window.dpClose=function(){document.getElementById('dp-panel').classList.remove('open');document.getElementById('dp-pill').style.display='flex';};
  window.dpQ=function(i){var b=document.getElementById('dpb'+i);if(b)b.classList.toggle('open');};
  document.addEventListener('keydown',function(e){if(e.key==='Escape')dpClose();});
})();
</script>
<?php
        return ob_get_clean();
    }

    // ─────────────────────────────────────────────────────────────────
    // Settings
    // ─────────────────────────────────────────────────────────────────

    private function settings(): array
    {
        if (self::$cfg !== null) return self::$cfg;
        $row = \DB::one("SELECT settings FROM plugins WHERE plugin_id = 'devprofiler'");
        self::$cfg = json_decode($row['settings'] ?? '{}', true) ?: [];
        return self::$cfg;
    }

    public function uninstall(): void {}
}


// ═════════════════════════════════════════════════════════════════════
// PDOWrapper — delegação via __call, SEM extends \PDO
//
// Não extende PDO porque:
//   - PDO::__construct() exige DSN/credenciais — não podemos passar
//   - PHP 8+ detecta assinaturas incompatíveis e lança Fatal Error
//
// Como funciona:
//   - Todos os métodos do PDO são delegados via __call() para $inner
//   - prepare() e exec() são sobrescritos explicitamente para medir
//   - O Reflection só exige que o valor atribuído seja um objeto;
//     não verifica o tipo estático da propriedade privada $pdo
// ═════════════════════════════════════════════════════════════════════

class PDOWrapper extends \PDO
{
    private \PDO $inner;

     public static function wrap(\PDO $inner): self
    {
        // Cria a instância SEM chamar __construct() do PDO
        $instance = (new \ReflectionClass(static::class))->newInstanceWithoutConstructor();
        $instance->inner = $inner;
        return $instance;
    }

    public function __construct(\PDO $inner)
    {
        $this->inner = $inner;
    }

    /** Delega qualquer método não sobrescrito direto para o PDO real */
    public function __call(string $name, array $args): mixed
    {
        return $this->inner->$name(...$args);
    }

    /** Sobrescreve prepare() para retornar um PDOStatementWrapper */
    public function prepare(string $sql, array $opts = []): \PDOStatement|false
    {
        $stmt = $this->inner->prepare($sql, $opts);
        if ($stmt === false) return false;
        return PDOStatementWrapper::wrap($stmt, $sql); // em vez de new PDOStatementWrapper(...)
    }

    public function fetch(int $m = \PDO::FETCH_DEFAULT, int $o = \PDO::FETCH_ORI_NEXT, int $off = 0): mixed
    {
        return $this->inner->fetch($m, $o, $off);
    }

    /** Sobrescreve exec() para medir queries diretas */
    public function exec(string $sql): int|false
    {
        $t   = microtime(true);
        $res = $this->inner->exec($sql);
        Plugin::recordQuery($sql, (microtime(true) - $t) * 1000);
        return $res;
    }

    /** Sobrescreve query() para medir queries diretas */
    public function query(string $sql, mixed ...$args): \PDOStatement|false
    {
        $t    = microtime(true);
        $stmt = $this->inner->query($sql, ...$args);
        Plugin::recordQuery($sql, (microtime(true) - $t) * 1000);
        return $stmt;
    }

    /** Passthrough explícito para lastInsertId (usado com frequência pelo DB::exec) */
    public function lastInsertId(?string $name = null): string|false
    {
        return $this->inner->lastInsertId($name);
    }
}


// ═════════════════════════════════════════════════════════════════════
// PDOStatementWrapper — delegação via __call, SEM extends \PDOStatement
//
// PDOStatement não pode ser instanciado diretamente e seus construtores
// são internos do PHP. Extender e sobrescrever execute() causa
// "Declaration must be compatible" em PHP 8.1+.
//
// SOLUÇÃO: retornamos o PDOStatement real do $inner->prepare(),
// mas ANTES de retorná-lo registramos um wrapper que substitui
// o método execute() usando Closure binding.
//
// Na prática: o DB do FlexCore chama $stmt->execute($params) no
// PDOStatement retornado por prepare(). Substituímos esse objeto
// por um wrapper que mede e delega.
// ═════════════════════════════════════════════════════════════════════

class PDOStatementWrapper extends \PDOStatement
{
    public \PDOStatement $inner;
    public string $sql;

    public static function wrap(\PDOStatement $inner, string $sql): self
    {
        $instance        = (new \ReflectionClass(static::class))->newInstanceWithoutConstructor();
        $instance->inner = $inner;
        $instance->sql   = $sql;

        // Copia o estado interno do PDOStatement original para este objeto
        // usando Reflection para acessar as propriedades internas
        $innerRef = new \ReflectionObject($inner);
        $outerRef = new \ReflectionObject($instance);

        foreach ($innerRef->getProperties() as $prop) {
            $prop->setAccessible(true);
            $name = $prop->getName();
            
            if ($name === 'queryString') continue; // readonly, pula
            
            if ($outerRef->hasProperty($name)) {
                $outerProp = $outerRef->getProperty($name);
                $outerProp->setAccessible(true);
                $outerProp->setValue($instance, $prop->getValue($inner));
            }
        }

        return $instance;
    }

    public function execute(?array $params = null): bool
    {
        $t   = microtime(true);
        $res = $this->inner->execute($params);
        Plugin::recordQuery($this->sql, (microtime(true) - $t) * 1000);
        return $res;
    }

    public function fetch(int $m = \PDO::FETCH_DEFAULT, int $o = \PDO::FETCH_ORI_NEXT, int $off = 0): mixed
    {
        return $this->inner->fetch($m, $o, $off);
    }

    public function fetchAll(int $m = \PDO::FETCH_DEFAULT, mixed ...$a): array
    {
        return $this->inner->fetchAll($m, ...$a);
    }

    public function fetchColumn(int $c = 0): mixed { return $this->inner->fetchColumn($c); }
    public function rowCount(): int                { return $this->inner->rowCount(); }
    public function columnCount(): int             { return $this->inner->columnCount(); }
    public function closeCursor(): bool            { return $this->inner->closeCursor(); }

    public function __call(string $name, array $args): mixed
    {
        return $this->inner->$name(...$args);
    }
}
