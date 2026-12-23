<?php
/**
 * Relatório de Gás — documento de impressão independente.
 * Reutiliza todas as consultas, cálculos e filtros do dashboard.
 * Não grava nenhum dado. PHP 8+.
 */
define('RELATORIO_GAS_DADOS_ONLY', true);
require __DIR__ . '/relatorio_gas_teste.php';

// Formatação e indicadores: os valores são exatamente os calculados pelo dashboard.
$moeda = static fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$numero = static fn($v, $casas = 2) => number_format((float)$v, $casas, ',', '.');
$nomePeriodo = $tipoPeriodo === 'anual' ? $anoSelecionado : $formatarMes($mesSelecionado);
$nomeUnidade = $unidade === 'todas' ? 'Todas as unidades' : $unidade;

// Ciclos com a mesma regra de vigência da página principal.
$notasVigencia = array_values($notasGasHistorico);
$ciclosExibidos = [];
foreach ($notasVigencia as $indice => $nota) {
    $idCiclo = (int)$nota['id'];
    $ciclo = $ciclosGas[$idCiclo] ?? null;
    if (!$ciclo || $ciclo['total_os'] === 0) continue;
    $fimVigencia = isset($notasVigencia[$indice + 1])
        ? ($notasVigencia[$indice + 1]['inicio_vigencia'] ?: $notasVigencia[$indice + 1]['data_emissao'] . ' 00:00:00')
        : null;
    $inicioReal = substr($ciclo['inicio_vigencia'], 0, 10);
    $inicioExibicao = $tipoPeriodo === 'mensal' ? max($inicioReal, $dataInicio) : $inicioReal;
    $inicioDia = date('d/m/Y', strtotime($inicioExibicao));
    $fimDia = $fimVigencia !== null
        ? date('d/m/Y', strtotime($fimVigencia) - (substr($fimVigencia, 11, 8) === '00:00:00' ? 1 : 0))
        : null;
    if ($tipoPeriodo === 'mensal' && $fim <= new DateTimeImmutable('today')) {
        $ultimoDiaMes = $fim->modify('-1 day')->format('Y-m-d');
        $fimRealCiclo = $fimVigencia !== null
            ? date('Y-m-d', strtotime($fimVigencia) - (substr($fimVigencia, 11, 8) === '00:00:00' ? 1 : 0))
            : $ultimoDiaMes;
        $fimDia = date('d/m/Y', strtotime(min($fimRealCiclo, $ultimoDiaMes)));
    }
    $ciclosExibidos[] = [
        'ciclo' => $ciclo,
        'vigente' => $fimVigencia === null,
        'periodo' => $fimDia !== null ? $inicioDia . ' até ' . $fimDia : 'A partir de ' . $inicioDia,
    ];
}
$paginasCiclos = array_chunk($ciclosExibidos, 3);
if (!$paginasCiclos) $paginasCiclos = [[]];

// Paleta de gráficos apenas para apresentação, sem alterar os números.
$paleta = ['#2563eb','#0ea5e9','#14b8a6','#7c3aed','#f59e0b','#ef4444','#06b6d4','#84cc16'];
$fatias = [];
$acumulado = 0.0;
foreach (array_values($horasEmpilhadeiras) as $i => $horas) {
    if ($totalHoras <= 0 || $horas <= 0) continue;
    $novo = $acumulado + ($horas / $totalHoras) * 100;
    $fatias[] = $paleta[$i % count($paleta)] . ' ' . $acumulado . '% ' . $novo . '%';
    $acumulado = $novo;
}
$gradiente = $fatias ? 'conic-gradient(' . implode(',', $fatias) . ')' : '#e2e8f0';
$maiorGrafico = max(1, $graficoEmpilhadeiras ? max($graficoEmpilhadeiras) : 0);
$maiorMes = max(1, $graficoMensalKg ? max($graficoMensalKg) : 0);

// Paginação por grupo de O.S. As descrições permanecem completas.
$paginasOS = [];
$paginaAtual = [];
$pesoAtual = 0;
foreach ($registros as $registro) {
    $texto = (string)($registro['relatorio_final'] ?? '');
    $linhasExtras = max(1, (int)ceil(strlen($texto) / 125));
    $peso = 2 + $linhasExtras;
    if ($paginaAtual && ($pesoAtual + $peso > 29 || count($paginaAtual) >= 5)) {
        $paginasOS[] = $paginaAtual;
        $paginaAtual = [];
        $pesoAtual = 0;
    }
    $paginaAtual[] = $registro;
    $pesoAtual += $peso;
}
if ($paginaAtual || !$paginasOS) $paginasOS[] = $paginaAtual;

function abrirFolhaGas(string $secao, string $subtitulo, bool $mostrarTitulos = true, string $classeExtra = ""): void { ?>
<section class="folha <?= h($classeExtra) ?>">
    <div class="faixa-topo"><img src="assets/img/cabecalho.svg" alt=""></div>
    <div class="marca-dagua"><img src="assets/img/marca_dagua.svg" alt=""></div>
    <div class="cabecalho-documento<?= $mostrarTitulos ? '' : ' cabecalho-continuacao' ?>">
        <?php if ($mostrarTitulos): ?>
        <div class="cabecalho-texto">
            <div class="eyebrow">EMPRESA EXEMPLO / RELATÓRIOS</div>
            <h1>Controle Mensal de Gás das Empilhadeiras</h1>
            <p><?= h($secao) ?> · <?= h($subtitulo) ?></p>
        </div>
        <?php endif; ?>
        <img class="logo-empresa" src="assets/img/logo.svg" alt="Empresa Exemplo">
    </div>
    <div class="conteudo-folha">
<?php }

function fecharFolhaGas(): void { ?>
    </div>

    <div class="timbrado-rodape">
        <strong>EMPRESA EXEMPLO</strong>
        <span>Endereço da empresa</span>
        <span>www.example.com</span>           
</div>

</section>
<?php }

?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Relatório de Gás — Empresa Exemplo — <?= h($nomePeriodo) ?></title>


<style>
:root{color-scheme:light}
*{box-sizing:border-box}
html,body{margin:0;background:#e8eef5;color:#193047;font-family:Arial,'Segoe UI',sans-serif}

.barra-acoes{position:sticky;top:0;z-index:100;display:flex;justify-content:center;gap:12px;padding:12px;background:#102b4b;color:#fff}
.barra-acoes button,.barra-acoes a{border:0;border-radius:7px;background:#1679d7;color:#fff;padding:10px 18px;font-weight:700;text-decoration:none;cursor:pointer;font-size:13px}
.barra-acoes a{background:#3b536a}

/* FOLHA A4 HORIZONTAL */
.folha{
    width:297mm;
    min-height:210mm;
    position:relative;
    margin:14px auto;
    background:#fff;
    overflow:hidden;
    box-shadow:0 6px 24px #11284022;
    break-after:page;
    page-break-after:always;
    isolation:isolate;
}
.folha:last-of-type{break-after:auto;page-break-after:auto}

/* TIMBRADO */
.faixa-topo{position:absolute;top:0;left:0;width:100%;height:27mm;z-index:1}
.faixa-topo img{width:100%;height:100%;object-fit:fill;display:block}

.marca-dagua{
    position:absolute;
    top:79mm;
    left:96mm;
    width:105mm;
    height:105mm;
    z-index:0;
    pointer-events:none;
    opacity:.28;
}
.marca-dagua img{width:100%;height:100%;object-fit:contain}

.cabecalho-documento{
    position:relative;
    z-index:2;
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:28mm 11mm 4mm;
    min-height:47mm;
    gap:8mm;
}
.logo-empresa{width:33mm;height:auto;max-height:17mm;object-fit:contain;flex-shrink:0}

/* PÁGINA DE CONTINUAÇÃO */
.cabecalho-continuacao{
    min-height:43mm;
    padding-top:28mm;
    padding-bottom:4mm;
    justify-content:flex-end;
}

/* CABEÇALHOS */
.eyebrow{font-size:9px;letter-spacing:1.2px;color:#365c84;font-weight:800}
h1{font-size:20px;line-height:1.22;margin:3mm 0 1mm;color:#15395e}
.cabecalho-documento p{font-size:11px;margin:0;color:#5e7186}

.conteudo-folha{
    position:relative;
    z-index:2;
    padding:3mm 11mm 11mm;
}

h2{font-size:15px;color:#163a5d;margin:0 0 6px}
h3{font-size:11px;margin:0 0 4px;color:#163a5d}
.sub{font-size:10px;color:#64748b;margin:2mm 0 4mm;line-height:1.4}

.campo-info{
    display:flex;
    gap:8mm;
    flex-wrap:wrap;
    padding:3mm 4mm;
    background:#f0f6fc;
    border:1px solid #d6e4f1;
    border-radius:5px;
    margin-bottom:4mm;
    font-size:10px;
}
.campo-info span{color:#516479}
.campo-info strong{color:#173a5b}

.card{
    border:1px solid #d5e2ef;
    border-radius:7px;
    background:rgba(255,255,255,.94);
    padding:4mm;
    margin-bottom:3mm;
    break-inside:avoid;
}

/* CICLOS DE ABASTECIMENTO */
.ciclos-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:3mm;
    align-items:start;
}
.ciclos-grid .card{margin-bottom:0}
.ciclos-grid .metricas-ciclo{gap:2mm}
.ciclos-grid .ciclo-campo{margin:1.5mm 0}

.ciclo-head{display:flex;justify-content:space-between;align-items:center;gap:8px}
.status{border:1px solid #94cbb1;color:#13623f;border-radius:12px;padding:3px 8px;font-size:9px;font-weight:700}
.status.fechado{color:#455b6e;border-color:#c7d4e1}
.ciclo-campo{font-size:10px;margin:2mm 0;color:#344b60}

.metricas-ciclo{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    border-top:1px solid #d7e2ec;
    margin-top:3mm;
    padding-top:3mm;
    gap:3mm;
}
.metricas-ciclo small,.indicador small{display:block;color:#5f7488;font-size:9px;margin-bottom:3px}
.metricas-ciclo strong{font-size:11px;color:#15395e}

/* INDICADORES */
.indicadores{
    display:grid;
    grid-template-columns:repeat(5,minmax(0,1fr));
    gap:3mm;
    margin:0 0 3mm;
}
.indicador{
    background:#eff6fd;
    border:1px solid #c9dcee;
    border-radius:6px;
    padding:3mm;
    min-height:22mm;
}
.indicador strong{display:block;font-size:17px;color:#164875}
.indicador p{font-size:9px;color:#556b80;margin:3px 0 0}

.indicadores-titulo{margin-top:6mm;margin-bottom:2mm}
.indicadores-titulo h2{font-size:14px;margin:0}

/* GRÁFICOS */
.graficos{display:grid;grid-template-columns:1fr 1fr;gap:4mm}
.grafico{
    border:1px solid #d5e1ed;
    border-radius:7px;
    background:#fff;
    padding:4mm;
    min-height:62mm;
    break-inside:avoid;
}
.grafico h2{font-size:15px;margin-bottom:2mm}
.grafico p{font-size:9px;color:#61758b;margin:0 0 2mm}

.rosca-flex{display:flex;align-items:center;gap:7mm;margin-top:3mm}
.rosca{width:43mm;height:43mm;flex-shrink:0;border-radius:50%;display:flex;align-items:center;justify-content:center}
.rosca-interior{width:27mm;height:27mm;border-radius:50%;background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}
.rosca-interior strong{font-size:17px;color:#17375c}
.rosca-interior span{font-size:8px}

.legenda{flex:1;font-size:9px}
.legenda div{margin:2mm 0;display:flex;justify-content:space-between;gap:3mm}
.barra-linha{margin:4mm 0}
.barra-titulo{display:flex;justify-content:space-between;font-size:10px;font-weight:700;margin-bottom:2mm}
.trilha{height:9mm;background:#e8f1fc;border-radius:7px;overflow:hidden}
.preenchimento{height:100%;background:linear-gradient(90deg,#0ea5e9,#2563eb);border-radius:7px}

.colunas{height:41mm;display:flex;align-items:flex-end;justify-content:space-evenly;gap:2mm;padding-top:5mm}
.coluna-item{height:100%;flex:1;max-width:32mm;display:flex;flex-direction:column;align-items:center;justify-content:end;gap:2mm;text-align:center}
.coluna-valor{font-size:8px;white-space:nowrap;font-weight:700}
.coluna-area{height:26mm;width:100%;max-width:19mm;background:#eaf1f8;display:flex;align-items:flex-end}
.coluna-barra{background:#2d779a;width:100%;min-height:1px}
.coluna-label{font-size:8px;max-width:100%;overflow-wrap:anywhere}

/* TABELAS */
.tabela{width:100%;border-collapse:collapse;font-size:9px;table-layout:fixed}
.tabela th{background:#eaf2f9;color:#344c65;font-size:8px;text-align:left}
.tabela th,.tabela td{
    border:1px solid #d8e2ec;
    padding:2mm 1.5mm;
    vertical-align:top;
    overflow-wrap:anywhere;
}
.tabela .descricao td{
    background:#f7faff;
    font-size:9px;
    line-height:1.3;
    padding:2mm 2.5mm;
    border-bottom:2px solid #91abc4;
}
.tabela strong{font-weight:800}

.observacao{font-size:9px;line-height:1.4;color:#52677a;margin-top:4mm}
.vazio{padding:5mm;text-align:center;color:#6b7280}

/* LANÇAMENTOS — DENSIDADE ORIGINAL */
.folha-lancamentos .conteudo-folha{
    padding-top:1mm;
    padding-bottom:10mm;
}

.folha-lancamentos .tabela{font-size:8.2px}
.folha-lancamentos .tabela th{font-size:7.7px}
.folha-lancamentos .tabela th,
.folha-lancamentos .tabela td{
    padding:1.35mm 1.2mm;
    line-height:1.24;
}
.folha-lancamentos .tabela .descricao td{
    padding:1.65mm 2mm;
    font-size:8px;
    line-height:1.3;
}
.folha-lancamentos .tabela .descricao td div{margin-top:1mm}

.folha-lancamentos .observacoes-finais{
    max-width:74%;
    margin-top:2.5mm;
}
.folha-lancamentos .observacao{
    font-size:8px;
    line-height:1.35;
    margin-top:2mm;
}

/* CARIMBO — ACOMPANHA O CONTEÚDO */
.carimbo-emissao{
    position:relative;
    display:block;
    width:62mm;
    min-width:57mm;
    max-width:62mm;
    margin:4mm 0 0 auto;
    right:auto;
    bottom:auto;
    border:1.5px solid #a6292d;
    border-radius:2px;
    padding:2mm 2.5mm;
    color:#8a2027;
    text-align:center;
    font-size:8px;
    line-height:1.35;
    font-weight:700;
    z-index:5;
    background:rgba(255,255,255,.96);
    break-inside:avoid;
    page-break-inside:avoid;
}
.carimbo-emissao strong{display:block;font-size:9px}
.carimbo-emissao span{display:block}

/* RODAPÉ INSTITUCIONAL */
.timbrado-rodape{
    position:absolute;
    bottom:3mm;
    left:11mm;
    right:11mm;
    z-index:5;
    text-align:center;
    font-family:Arial,sans-serif;
    font-size:9px;
    line-height:1.35;
    color:#183b65;
    background:#fff;
    padding:1mm 0;
}
.timbrado-rodape strong{
    display:block;
    font-size:10px;
    font-weight:800;
}
.timbrado-rodape span{display:block}

/* IMPRESSÃO */
@page{size:A4 landscape;margin:0}

@media print{
    html,body{background:#fff!important}
    *{
        -webkit-print-color-adjust:exact!important;
        print-color-adjust:exact!important;
    }
    .barra-acoes{display:none!important}
    .folha{
        width:297mm;
        min-height:210mm;
        height:210mm;
        margin:0;
        box-shadow:none;
        break-after:page;
        page-break-after:always;
    }
    .folha:last-of-type{
        break-after:auto;
        page-break-after:auto;
    }
}

@media screen and (max-width:1100px){
    .folha{transform-origin:top center}
}
</style>

</head><body>
<div class="barra-acoes"><a href="relatorio_gas_teste.php?<?= h(http_build_query($_GET)) ?>">Voltar ao relatório</a><button type="button" onclick="window.print()">Imprimir / Salvar PDF</button></div>
<?php foreach ($paginasCiclos as $idxPagina => $grupoCiclos): ?>
    <?php abrirFolhaGas($idxPagina === 0 ? 'Histórico de ciclos de abastecimento' : 'Continuação dos ciclos de abastecimento', $nomePeriodo); ?>
    <div class="campo-info"><span>Período: <strong><?= h($nomePeriodo) ?></strong></span><span>Unidade: <strong><?= h($nomeUnidade) ?></strong></span><span>Empilhadeiras: <strong><?= in_array('todas', $empilhadeirasSelecionadas, true) ? 'Todas' : h(implode(', ', $empilhadeirasSelecionadas)) ?></strong></span></div>
    <h2>Histórico de Ciclos de Abastecimento</h2>
    <p class="sub">Cada ciclo utiliza o preço vigente na data da O.S.; os totais consideram apenas o período filtrado.</p>
    <?php if (!$grupoCiclos): ?>
    <div class="card">Nenhum ciclo com O.S. encontrado para os filtros selecionados.</div>
    <?php else: ?>
        <div class="<?= count($grupoCiclos) > 1 ? 'ciclos-grid' : '' ?>">
            <?php foreach ($grupoCiclos as $i => $item): $ciclo=$item['ciclo']; ?>
            <div class="card">
                <div class="ciclo-head">
                    <h3>Ciclo <?= $idxPagina*3+$i+1 ?> — <?= $item['vigente'] ? 'Preço vigente no período' : 'Preço anterior' ?></h3>
                    <span class="status <?= $item['vigente'] ? '' : 'fechado' ?>">
                        <?= $item['vigente'] ? 'Em vigor no período' : 'Encerrado' ?>
                    </span>
                </div>
                <div class="ciclo-campo"><strong>NF <?= h($ciclo['numero_nf']) ?></strong></div>
                <div class="ciclo-campo">Período em que o preço foi aplicado: <strong><?= h($item['periodo']) ?></strong></div>
                <div class="metricas-ciclo">
                    <span><small>Preço por KG</small><strong>R$ <?= $numero($ciclo['preco_kg'],4) ?></strong></span>
                    <span><small>O.S. vinculadas</small><strong><?= (int)$ciclo['total_os'] ?></strong></span>
                    <span><small>KG estimados</small><strong><?= $numero($ciclo['kg_estimados']) ?> kg</strong></span>
                    <span><small>Custo no período</small><strong><?= $moeda($ciclo['custo_estimado']) ?></strong></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($idxPagina === array_key_last($paginasCiclos)): ?>
    <div class="indicadores-titulo"><h2>Indicadores do período</h2></div>

<div class="indicadores">
    <div class="indicador"><small>O.S. com checklist de gás</small><strong><?= $total ?></strong></div>
    <div class="indicador"><small>Empilhadeiras identificadas</small><strong><?= $identificados ?></strong></div>
    <div class="indicador"><small>Sem identificação</small><strong><?= $naoIdentificados ?></strong></div>
    <div class="indicador"><small>KG estimados no período</small><strong><?= $numero($totalKgEstimado) ?> KG</strong><p><?= $totalComCalculo ?> calculadas | <?= $totalSemCalculo ?> sem cálculo</p></div>
    <div class="indicador"><small>Custo estimado de gás</small><strong><?= $totalComCusto ? $moeda($totalCustoEstimado) : 'R$ —' ?></strong><p><?= $totalSemCusto ?> O.S. sem custo calculado</p></div>
</div>
    <?php endif; ?>
    <?php fecharFolhaGas(); ?>
<?php endforeach; ?>

<?php abrirFolhaGas('Indicadores e desempenho', $nomePeriodo); ?>
<div class="graficos">
    <section class="grafico"><h2>Horas trabalhadas por empilhadeira</h2><p>Participação percentual no período selecionado.</p>
        <?php if ($totalHoras > 0): ?>
        <div class="rosca-flex"><div class="rosca" style="background:<?= h($gradiente) ?>"><div class="rosca-interior"><strong><?= $numero($totalHoras,1) ?> h</strong><span>Total de horas</span></div></div>
            <div class="legenda"><?php foreach ($horasEmpilhadeiras as $nome=>$horas): ?><div><span><?= h($nome) ?></span><strong><?= $numero($horas,1) ?> h · <?= $numero($percentuaisHorimetro[$nome],1) ?>%</strong></div><?php endforeach; ?></div></div>
        <?php else: ?><div class="vazio">Sem horas calculadas no período.</div><?php endif; ?>
    </section>
    <section class="grafico"><h2>Consumo estimado por hora (KG/h)</h2><p>Comparativo por empilhadeira.</p>
        <?php if ($consumoKgPorHora): foreach ($consumoKgPorHora as $nome=>$d): ?>
        <div class="barra-linha"><div class="barra-titulo"><span><?= h($nome) ?></span><span><?= $d['kg_hora'] !== null ? $numero($d['kg_hora'],3).' kg/h' : 'Sem horas' ?></span></div><div class="trilha"><div class="preenchimento" style="width:<?= $d['kg_hora']===null ? 0 : min(100,max(0,$d['kg_hora']*100)) ?>%"></div></div><small><?= $numero($d['kg']) ?> kg estimados · <?= $numero($d['horas'],1) ?> horas</small></div>
        <?php endforeach; else: ?><div class="vazio">Sem dados no período.</div><?php endif; ?>
    </section>
    <section class="grafico"><h2>Abastecimento por empilhadeira</h2><p>KG estimados por máquina.</p>
        <div class="colunas"><?php foreach ($graficoEmpilhadeiras as $nome=>$kg): ?><div class="coluna-item"><div class="coluna-valor"><?= $numero($kg) ?> KG</div><div class="coluna-area"><div class="coluna-barra" style="height:<?= max(0, min(100,($kg/$maiorGrafico)*100)) ?>%"></div></div><div class="coluna-label"><?= h($nome) ?></div></div><?php endforeach; ?></div>
    </section>
    <section class="grafico"><h2>Gasto mensal de gás (KG e R$)</h2><p>KG por mês e valores estimados pelas NFs vigentes em cada O.S.</p>
        <div class="colunas"><?php foreach ($graficoMensalKg as $mes=>$kg): ?><div class="coluna-item"><div class="coluna-valor"><?= $numero($kg) ?> KG<?php if ($graficoMensalReais[$mes] !== null): ?><div style="color:#a15b10"><?= $moeda($graficoMensalReais[$mes]) ?></div><?php endif; ?></div><div class="coluna-area"><div class="coluna-barra" style="height:<?= max(0,min(100,($kg/$maiorMes)*100)) ?>%"></div></div><div class="coluna-label"><?= h($formatarMes($mes)) ?></div></div><?php endforeach; ?></div>
    </section>
</div>
<?php fecharFolhaGas(); ?>

<?php foreach ($paginasOS as $pagina => $grupoOS): ?>
    <?php abrirFolhaGas('Lançamentos e ordens de serviço', $nomePeriodo, $pagina === 0, 'folha-lancamentos'); ?>
    <?php if ($pagina === 0): ?>
    <h2>Lançamentos do período · <?= $total ?> O.S. encontradas</h2>
    <?php endif; ?>
    <table class="tabela"><colgroup><col style="width:9%"><col style="width:6%"><col style="width:13%"><col style="width:19%"><col style="width:12%"><col style="width:7%"><col style="width:7%"><col style="width:9%"><col style="width:9%"><col style="width:9%"></colgroup><thead><tr><th>Data</th><th>O.S.</th><th>Unidade</th><th>Empilhadeira*</th><th>Técnico</th><th>Antes</th><th>Depois</th><th>KG estimados</th><th>Preço/KG</th><th>Custo</th></tr></thead><tbody>
    <?php if (!$grupoOS): ?><tr><td colspan="10">Nenhum abastecimento registrado no período.</td></tr><?php endif; ?>
    <?php foreach ($grupoOS as $r): ?>
    <tr><td><?= date('d/m/Y',strtotime($r['data_registro'])) ?></td><td><?= h($r['id']) ?></td><td><?= h($r['unidade']) ?></td><td><?= h($r['empilhadeira']) ?></td><td><?= h($r['tecnico']) ?></td><td><?= h($r['nivel_gas_antes'] ?: '—') ?></td><td><?= h($r['nivel_gas_depois'] ?: '—') ?></td><td><strong><?= $r['kg_estimado']===null ? 'Não calculado' : $numero($r['kg_estimado']).' KG' ?></strong></td><td><?= $r['preco_kg']===null ? '—' : 'R$ '.$numero($r['preco_kg'],4) ?></td><td><?= $r['custo_estimado']===null ? 'Não calculado' : $moeda($r['custo_estimado']) ?></td></tr>
    <tr class="descricao"><td colspan="10"><strong>DESCRIÇÃO DO ABASTECIMENTO — O.S. <?= h($r['id']) ?></strong><div><?= nl2br(h($r['relatorio_final'] ?: '—')) ?></div></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php if ($pagina === array_key_last($paginasOS)): ?>
        <div class="observacoes-finais">
        <div class="observacao">Os KG apresentados são estimativas teóricas baseadas nas leituras do indicador e na capacidade considerada de 20 KG por cilindro.</div>
        <div class="observacao">* As informações de abastecimento e identificação das empilhadeiras são obtidas dos registros das Ordens de Serviço (O.S.) preenchidas pelos técnicos responsáveis.</div>
        </div>
        <div class="carimbo-emissao">
            <strong>DOCUMENTO EMITIDO</strong>
            <span>Emitido em: <?= date('d/m/Y') ?> às <?= date('H:i:s') ?></span>
            <span>EMPRESA EXEMPLO | RELATÓRIO DE GÁS</span>
        </div>
    <?php endif; ?>
    <?php fecharFolhaGas(); ?>
<?php endforeach; ?>
</body></html>
