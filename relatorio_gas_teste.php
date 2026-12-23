<?php
/**
 * Relatório de Gás — TESTE (somente leitura)
 * Utiliza config/conexao.php, sem salvar ou alterar dados.
 */
require_once __DIR__ . '/config/conexao.php';
function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Identifica a empilhadeira a partir da descrição
 * e da unidade registrada na manutenção.
 *
 * GLP FILIAL SUL é uma classificação provisória.
 * Não representa um número de máquina confirmado.
 */
function identificarEmpilhadeira(
    ?string $texto,
    ?string $unidade = null
): string {     
    $texto = (string) $texto;
    $unidade = trim((string) $unidade);
   
    if ($unidade === 'FILIAL SUL') {
        return 'GLP 01 — FILIAL SUL';
    }

    $unidades = [
        'FILIAL SUL' => 'FILIAL SUL',
        'Filial Centro' => 'FILIAL CENTRO',
        'Filial Norte' => 'FILIAL NORTE'
    ];
    if (!isset($unidades[$unidade])) {
        return 'Não identificada';
    }
    $identificadas = [];
    for ($numero = 1; $numero <= 99; $numero++) {
        $padrao = '/\b(?:GLP\s*0*' . $numero .
            '|EMPILHADEIRA\s*(?:GLP\s*)?0*' . $numero .
            ')(?![0-9])/iu';
        if (preg_match($padrao, $texto)) {
            $identificadas[] = sprintf(
                'GLP %02d — %s',
                $numero,
                $unidades[$unidade]
            );
        }
    }
    $identificadas = array_unique($identificadas);
    if (!empty($identificadas)) {
        return implode(', ', $identificadas);
    }
    // Compatibilidade exclusiva com registros antigos da FILIAL SUL.
    if (
        $unidade === 'FILIAL SUL' &&
        preg_match('/\b(?:GLP\s+FILIAL\s+SUL|EMPILHADEIRA\s+FILIAL\s+SUL)\b/iu', $texto)
    ) {
        return 'GLP 01 — FILIAL SUL';
    }
    return 'Não identificada';
}

/**
 * Calcula a reposição teórica de GLP em KG.
 *
 * Capacidade considerada: 20 KG por cilindro.
 *
 * ATENÇÃO:
 * O cálculo pressupõe que as frações do indicador
 * correspondam proporcionalmente à massa de GLP.
 * Essa hipótese ainda precisa de validação técnica.
 *
 * Retorna null quando não é possível calcular.
 */
function calcularGasEstimado(
    ?string $nivelAntes,
    ?string $nivelDepois
): ?float {
    $capacidadeKg = 20.0;
    $niveis = [
        'E (Vazio)' => 0.0,
        '1/4' => 0.25,
        '1/2' => 0.50,
        '3/4' => 0.75,
        'F (Cheio)' => 1.0
    ];
    if (
        $nivelAntes === null ||
        $nivelDepois === null
    ) {
        return null;
    }
    $nivelAntes = trim($nivelAntes);
    $nivelDepois = trim($nivelDepois);
    if (
        !array_key_exists($nivelAntes, $niveis) ||
        !array_key_exists($nivelDepois, $niveis)
    ) {
        return null;
    }
    $fracaoAntes = $niveis[$nivelAntes];
    $fracaoDepois = $niveis[$nivelDepois];
    if ($fracaoDepois < $fracaoAntes) {
        return null;
    }
    return round(
        ($fracaoDepois - $fracaoAntes) * $capacidadeKg,
        2
    );
}
$mesAtual = date('Y-m');
$mesInformado = isset($_GET['mes']) && is_string($_GET['mes']) ? $_GET['mes'] : $mesAtual;
$mesSelecionado = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mesInformado) ? $mesInformado : $mesAtual;
$unidadesPermitidas = ['todas', 'Filial Centro', 'Filial Norte', 'FILIAL SUL'];
$unidade = isset($_GET['unidade']) && is_string($_GET['unidade']) ? $_GET['unidade'] : 'todas';
if (!in_array($unidade, $unidadesPermitidas, true)) {
    $unidade = 'todas';
}
// Identificações utilizadas pelo relatório.
$empilhadeirasPermitidas = [
    'todas',
    'GLP 01 — FILIAL NORTE',
    'GLP 02 — FILIAL NORTE',
    'GLP 03 — FILIAL NORTE',
    'GLP 01 — FILIAL SUL',
    'Não identificada'
];


// Prepara a seleção de uma ou várias empilhadeiras.
$empilhadeiraInformada = $_GET['empilhadeira'] ?? 'todas';

$empilhadeirasSelecionadas = is_array($empilhadeiraInformada)
    ? $empilhadeiraInformada
    : [$empilhadeiraInformada];

$empilhadeirasSelecionadas = array_values(array_unique(array_filter(
    $empilhadeirasSelecionadas,
    static fn($nome) => is_string($nome)
        && in_array($nome, $empilhadeirasPermitidas, true)
)));

if (!$empilhadeirasSelecionadas || in_array('todas', $empilhadeirasSelecionadas, true)) {
    $empilhadeirasSelecionadas = ['todas'];
}

// Compatibilidade temporária com o filtro atual.
$empilhadeiraSelecionada = $empilhadeirasSelecionadas[0];

/*
 * Define o tipo de consulta:
 * - mensal: somente o mês selecionado
 * - anual: janeiro a dezembro do ano selecionado
 */
$tipoPeriodo = $_GET['tipo_periodo'] ?? 'mensal';
if (!is_string($tipoPeriodo) ||
    !in_array($tipoPeriodo, ['mensal', 'anual'], true)) {
    $tipoPeriodo = 'mensal';
}
// Ano selecionado, mantendo 2026 como exemplo do filtro atual.
$anoSelecionado = $_GET['ano'] ?? substr($mesSelecionado, 0, 4);
if (!is_string($anoSelecionado) ||
    !preg_match('/^\d{4}$/', $anoSelecionado) ||
    (int) $anoSelecionado < 2000 ||
    (int) $anoSelecionado > 2100) {
    $anoSelecionado = substr($mesSelecionado, 0, 4);
}
if ($tipoPeriodo === 'anual') {
    // Intervalo: 01/01 até 31/12 do ano selecionado.
    $inicio = new DateTimeImmutable($anoSelecionado . '-01-01');
    $fim = $inicio->modify('+1 year');
} else {
    // Mantém o funcionamento mensal existente.
    $inicio = new DateTimeImmutable($mesSelecionado . '-01');
    $fim = $inicio->modify('+1 month');
    $anoSelecionado = substr($mesSelecionado, 0, 4);
}
$dataInicio = $inicio->format('Y-m-d');
$dataFim = $fim->format('Y-m-d');

/**
 * CONTROLE FINANCEIRO DE GÁS — TESTE
 *
 * Preços de aquisição por KG, separados por mês.
 *
 * Nenhum preço será presumido.
 * Os valores deverão ser confirmados com o financeiro.
 *
 * Futuramente, estes preços poderão vir do banco.
 */
$precosGasPorMes = [
    // '2026-08' => 0.00,
    // '2026-09' => 0.00,
    // '2026-10' => 0.00,
];

/**
 * Histórico de Notas Fiscais - Abastecimento Pit Stop
 * Consulta apenas notas emitidas antes do fim do período.
 * Não modifica dados do banco.
 */
$stmtNotasGas = $pdo->prepare("
    SELECT
        id,
        manutencao_id,
        numero_nf,
        fornecedor,
        data_emissao,
        quantidade_kg,
        valor_total,
        inicio_vigencia,
        preco_kg
    FROM notas_fiscais_gas
   WHERE COALESCE(inicio_vigencia, data_emissao) < :data_fim
   ORDER BY COALESCE(inicio_vigencia, data_emissao) ASC, id ASC
");
$stmtNotasGas->execute([
    ':data_fim' => $dataFim
]);
$notasGasHistorico = $stmtNotasGas->fetchAll(PDO::FETCH_ASSOC);

/**
 * Preço informado manualmente no relatório de teste.
 *
 * Este preço é utilizado apenas para simular os custos
 * do período consultado, sem gravar nada no banco.
 */
$precoKgManual = null;
$precoInformado = $_GET['preco_kg'] ?? '';
if (is_string($precoInformado)) {
    $precoNormalizado = str_replace(
        ',',
        '.',
        trim($precoInformado)
    );
    if (
        is_numeric($precoNormalizado) &&
        is_finite((float) $precoNormalizado) &&
        (float) $precoNormalizado > 0
    ) {
        $precoKgManual = round(
            (float) $precoNormalizado,
            2
        );
    }
}

/**
 * Consulta o preço de aquisição do KG para determinado mês.
 *
 * Retorna null quando não houver preço cadastrado.
 */
function obterPrecoGasMes(
    string $mes,
    array $precos
): ?float {
    if (!array_key_exists($mes, $precos)) {
        return null;
    }
    $preco = $precos[$mes];
    if (!is_numeric($preco) || (float) $preco <= 0) {
        return null;
    }
    return (float) $preco;
}
// Limita o escopo a registros com checklist de abastecimento,
// evitando multiplicação por outros serviços/fotos da mesma O.S.
$filtroUnidade = $unidade === 'todas'
    ? "AND m.unidade IN ('Filial Centro', 'Filial Norte', 'FILIAL SUL')"
    : 'AND m.unidade = :unidade';
$sql = "
    SELECT
        m.id,
        m.data_registro,
        m.unidade,
        m.tecnico,
        m.relatorio_final,
        m.nivel_gas_antes,
        m.nivel_gas_depois,
        m.horimetro_atual
    FROM manutencoes AS m
    WHERE m.data_registro >= :inicio
      AND m.data_registro < :fim
      {$filtroUnidade}
      AND EXISTS (
          SELECT 1
          FROM manutencoes_checklists AS c
          WHERE c.manutencao_id = m.id
            AND c.item = 'Abastecimento Gás'
      )
    ORDER BY m.data_registro DESC, m.id DESC
";
$parametros = [':inicio' => $dataInicio, ':fim' => $dataFim];
if ($unidade !== 'todas') {
    $parametros[':unidade'] = $unidade;
}
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $registros = $stmt->fetchAll();
    // Histórico mensal totalizado por quantidade de O.S. com checklist.
    $sqlHistorico = "
        SELECT DATE_FORMAT(m.data_registro, '%Y-%m') AS mes,
               COUNT(*) AS total
        FROM manutencoes AS m
        WHERE m.data_registro IS NOT NULL
          {$filtroUnidade}
          AND EXISTS (
              SELECT 1 FROM manutencoes_checklists AS c
              WHERE c.manutencao_id = m.id
                AND c.item = 'Abastecimento Gás'
          )
        GROUP BY DATE_FORMAT(m.data_registro, '%Y-%m')
        ORDER BY mes DESC
        LIMIT 12
    ";
    $stmtHistorico = $pdo->prepare($sqlHistorico);
    $stmtHistorico->execute($unidade === 'todas' ? [] : [':unidade' => $unidade]);
    $historico = $stmtHistorico->fetchAll();
    if ($tipoPeriodo === 'anual') {
        // Gráfico anual: janeiro a dezembro do ano consultado.
        $inicioGraficoMensal = $inicio->format('Y-m-d');
        $fimGraficoMensal = $fim->format('Y-m-d');
    } else {
        // Gráfico mensal: últimos 6 meses até o mês selecionado.
        $inicioGraficoMensal = $inicio->modify('-5 months')->format('Y-m-d');
        $fimGraficoMensal = $fim->format('Y-m-d');
    }
    $sqlHistoricoKg = "
        SELECT
            m.data_registro,
            m.relatorio_final,
            m.nivel_gas_antes,
            m.nivel_gas_depois
        FROM manutencoes AS m
        WHERE m.data_registro >= :inicio_grafico
          AND m.data_registro < :fim_grafico
          {$filtroUnidade}
          AND EXISTS (
              SELECT 1
              FROM manutencoes_checklists AS c
              WHERE c.manutencao_id = m.id
                AND c.item = 'Abastecimento Gás'
          )
        ORDER BY m.data_registro ASC, m.id ASC
    ";
    $parametrosHistoricoKg = [
        ':inicio_grafico' => $inicioGraficoMensal,
        ':fim_grafico' => $fimGraficoMensal
    ];
    if ($unidade !== 'todas') {
        $parametrosHistoricoKg[':unidade'] = $unidade;
    }
    $stmtHistoricoKg = $pdo->prepare($sqlHistoricoKg);
    $stmtHistoricoKg->execute($parametrosHistoricoKg);
    $historicoKgBase = $stmtHistoricoKg->fetchAll();
} catch (PDOException $e) {
    error_log('[Relatorio gas teste] ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível carregar o relatório de teste. Confira a conexão e as tabelas.');
}
// HISTÓRICO DE HORÍMETRO POR EMPILHADEIRA
$sqlHorimetro = "
    SELECT
        m.id,
        m.data_registro,
        m.unidade,
        m.relatorio_final,
        m.horimetro_atual
    FROM manutencoes AS m
    WHERE m.data_registro < :fim
      AND m.horimetro_atual IS NOT NULL
      AND EXISTS (
          SELECT 1
          FROM manutencoes_checklists AS c
          WHERE c.manutencao_id = m.id
            AND c.item = 'Abastecimento Gás'
      )
    ORDER BY m.data_registro ASC, m.id ASC
";
$stmtHorimetro = $pdo->prepare($sqlHorimetro);
$stmtHorimetro->execute([
    ':fim' => $dataFim
]);
$historicoHorimetro = $stmtHorimetro->fetchAll(PDO::FETCH_ASSOC);

// HORAS TRABALHADAS POR EMPILHADEIRA
$horasEmpilhadeiras = [];
$ultimaLeitura = [];
foreach ($historicoHorimetro as $registro) {
     // Respeita o filtro de unidade.
     if ($unidade !== 'todas' && $registro['unidade'] !== $unidade) {
        continue;
    }
    $empilhadeira = identificarEmpilhadeira(
        $registro['relatorio_final'],
        $registro['unidade']
    );
    // Ignora registros sem identificação ou com múltiplas empilhadeiras.
    if (
        $empilhadeira === 'Não identificada' ||
        strpos($empilhadeira, ',') !== false
    ) {
        continue;
    }
    // Cria dinamicamente a empilhadeira, respeitando empresa + número.
    if (!array_key_exists($empilhadeira, $horasEmpilhadeiras)) {
        $horasEmpilhadeiras[$empilhadeira] = 0.0;
    }
    $leitura = (float) $registro['horimetro_atual'];
    $data = $registro['data_registro'];
    if (isset($ultimaLeitura[$empilhadeira])) {
        $diferenca = $leitura - $ultimaLeitura[$empilhadeira];
        // Soma somente diferenças positivas no período selecionado.
        if ($diferenca > 0 && $data >= $dataInicio) {
            $horasEmpilhadeiras[$empilhadeira] += $diferenca;
        }
    }
    $ultimaLeitura[$empilhadeira] = $leitura;
}



// Filtra as horas pelas empilhadeiras selecionadas.
if (!in_array('todas', $empilhadeirasSelecionadas, true)) {
    foreach ($horasEmpilhadeiras as $nome => $horas) {
        if (!in_array($nome, $empilhadeirasSelecionadas, true)) {
            unset($horasEmpilhadeiras[$nome]);
        }
    }
}

arsort($horasEmpilhadeiras, SORT_NUMERIC);
// TOTAL DE HORAS TRABALHADAS
$totalHoras = array_sum($horasEmpilhadeiras);
// PORCENTAGEM POR EMPILHADEIRA
$percentuaisHorimetro = [];
foreach ($horasEmpilhadeiras as $nome => $horas) {
    $percentuaisHorimetro[$nome] = $totalHoras > 0
        ? round(($horas / $totalHoras) * 100, 1)
        : 0;
}
$total = count($registros);
$identificados = 0;
foreach ($registros as &$registro) {
    $registro['empilhadeira'] = identificarEmpilhadeira(
        $registro['relatorio_final'],
        $registro['unidade']
    );
}
unset($registro);

// Aplica a seleção múltipla aos registros carregados.
if (!in_array('todas', $empilhadeirasSelecionadas, true)) {
    $registros = array_values(array_filter(
        $registros,
        static function (array $registro) use ($empilhadeirasSelecionadas): bool {
            $maquinasRegistro = array_map(
                'trim',
                explode(',', $registro['empilhadeira'])
            );

            return count(array_intersect(
                $maquinasRegistro,
                $empilhadeirasSelecionadas
            )) > 0;
        }
    ));
}

/**
 * Calcula KG e custo estimado por O.S.
 *
 * Cada abastecimento utiliza o preço correspondente
 * à data e hora de vigência da nota fiscal.
 */
foreach ($registros as &$registro) {
    $registro['kg_estimado'] = calcularGasEstimado(
        $registro['nivel_gas_antes'],
        $registro['nivel_gas_depois']
    );
    $mesRegistro = substr(
        (string) $registro['data_registro'],
        0,
        7
    );
    
        // Identifica a Nota Fiscal vigente na data e hora da O.S.
        $precoKg = null;
        $notaFiscalId = null;
        $dataOS = (string) $registro['data_registro'];

        foreach ($notasGasHistorico as $nota) {
            $inicioVigencia = !empty($nota['inicio_vigencia'])
                ? $nota['inicio_vigencia']
                : $nota['data_emissao'] . ' 00:00:00';

            if (
                $inicioVigencia <= $dataOS &&
                (float) $nota['preco_kg'] > 0
            ) {
                $precoKg = (float) $nota['preco_kg'];
                $notaFiscalId = (int) $nota['id'];
            }
        }

        $registro['preco_kg'] = $precoKg;
        $registro['nota_fiscal_id'] = $notaFiscalId;

    $registro['custo_estimado'] = null;
    if (
        $registro['kg_estimado'] !== null &&
        $precoKg !== null
    ) {
        $registro['custo_estimado'] = round(
            $registro['kg_estimado'] * $precoKg,
            2
        );
    }
}
unset($registro);
unset($registro);


// ==========================================
// HISTÓRICO FINANCEIRO POR CICLO / NOTA FISCAL
// ==========================================

$ciclosGas = [];

foreach ($notasGasHistorico as $nota) {
    $idNF = (int) $nota['id'];

    $ciclosGas[$idNF] = [
        'nota_fiscal_id' => $idNF,
        'numero_nf' => $nota['numero_nf'],
        'inicio_vigencia' => $nota['inicio_vigencia']
            ?: $nota['data_emissao'] . ' 00:00:00',
        'preco_kg' => (float) $nota['preco_kg'],
        'total_os' => 0,
        'kg_estimados' => 0.0,
        'custo_estimado' => 0.0,
        'os_sem_calculo' => 0,
        'ordens_servico' => [],
        'empilhadeiras' => []
    ];
}

foreach ($registros as $registro) {
    $idNF = $registro['nota_fiscal_id'] ?? null;

    if ($idNF === null || !isset($ciclosGas[$idNF])) {
        continue;
    }

    $ciclo = &$ciclosGas[$idNF];

    $ciclo['total_os']++;

    if ($registro['kg_estimado'] !== null) {
        $ciclo['kg_estimados'] += (float) $registro['kg_estimado'];
    }

    if ($registro['custo_estimado'] !== null) {
        $ciclo['custo_estimado'] += (float) $registro['custo_estimado'];
    } else {
        $ciclo['os_sem_calculo']++;
    }

    $ciclo['ordens_servico'][] = $registro['id'];

    $nomeMaquina = $registro['empilhadeira'];

    if (!isset($ciclo['empilhadeiras'][$nomeMaquina])) {
        $ciclo['empilhadeiras'][$nomeMaquina] = [
            'total_os' => 0,
            'kg_estimados' => 0.0,
            'custo_estimado' => 0.0
        ];
    }

    $ciclo['empilhadeiras'][$nomeMaquina]['total_os']++;

    if ($registro['kg_estimado'] !== null) {
        $ciclo['empilhadeiras'][$nomeMaquina]['kg_estimados'] +=
            (float) $registro['kg_estimado'];
    }

    if ($registro['custo_estimado'] !== null) {
        $ciclo['empilhadeiras'][$nomeMaquina]['custo_estimado'] +=
            (float) $registro['custo_estimado'];
    }

    unset($ciclo);
}




$totalKgEstimado = 0.0;
$totalComCalculo = 0;
$totalSemCalculo = 0;
foreach ($registros as $registro) {
    if ($registro['kg_estimado'] !== null) {
        $totalKgEstimado += $registro['kg_estimado'];
        $totalComCalculo++;
    } else {
        $totalSemCalculo++;
    }
}
// Recalcula os indicadores conforme o filtro.
$total = count($registros);
$identificados = 0;
foreach ($registros as $registro) {
    if ($registro['empilhadeira'] !== 'Não identificada') {
        $identificados++;
    }
}
$naoIdentificados = $total - $identificados;

/**
 * Resumo financeiro do período selecionado.
 *
 * Apenas O.S. com KG calculado e preço por KG
 * cadastrado entram no total financeiro.
 */
$totalCustoEstimado = 0.0;
$totalComCusto = 0;
$totalSemCusto = 0;
foreach ($registros as $registro) {
    if ($registro['custo_estimado'] !== null) {
        $totalCustoEstimado += (float) $registro['custo_estimado'];
        $totalComCusto++;
    } else {
        $totalSemCusto++;
    }
}

/**
 * Prepara os dados para o gráfico de KG por empilhadeira.
 *
 * Utiliza apenas O.S. com:
 * - Uma única empilhadeira identificada;
 * - Leitura válida para estimativa de KG.
 *
 * O.S. com múltiplas empilhadeiras não são distribuídas
 * individualmente para evitar atribuições incorretas.
 */
$graficoEmpilhadeiras = [];
$unidadesGrafico = $unidade === 'todas'
    ? ['Filial Centro', 'Filial Norte', 'FILIAL SUL']
    : [$unidade];
$nomesUnidades = [
    'Filial Centro' => 'FILIAL CENTRO',
    'Filial Norte' => 'FILIAL NORTE',
    'FILIAL SUL' => 'FILIAL SUL'
];
foreach ($unidadesGrafico as $nomeUnidade) {
    $sufixo = $nomesUnidades[$nomeUnidade];
    foreach ($registros as $registro) {
        $empilhadeira = $registro['empilhadeira'];
        if (
            $registro['unidade'] === $nomeUnidade &&
            preg_match(
                '/^GLP \d{2} — ' . preg_quote($sufixo, '/') . '$/u',
                $empilhadeira
            )
        ) {
            $graficoEmpilhadeiras[$empilhadeira] = 0.0;
        }
    }
}
foreach ($registros as $registro) {
    if ($registro['kg_estimado'] === null) {
        continue;
    }
    $empilhadeira = $registro['empilhadeira'];
    if (strpos($empilhadeira, ',') !== false) {
        continue;
    }
    if (!array_key_exists($empilhadeira, $graficoEmpilhadeiras)) {
        continue;
    }
    $graficoEmpilhadeiras[$empilhadeira] +=
        (float) $registro['kg_estimado'];
}


// CONSUMO ESTIMADO DE GÁS POR HORA — EMPILHADEIRA
$consumoKgPorHora = [];

foreach ($graficoEmpilhadeiras as $empilhadeira => $kgEstimados) {
    $horas = (float) ($horasEmpilhadeiras[$empilhadeira] ?? 0);

    $consumoKgPorHora[$empilhadeira] = [
        'kg' => (float) $kgEstimados,
        'horas' => $horas,
        'kg_hora' => $horas > 0
            ? round((float) $kgEstimados / $horas, 3)
            : null
    ];
}

uasort($consumoKgPorHora, static function ($a, $b) {
    return ($b['kg_hora'] ?? -1) <=> ($a['kg_hora'] ?? -1);
});

$formatarMes = static function (string $mes): string {
    $dt = DateTimeImmutable::createFromFormat('!Y-m', $mes);
    return $dt ? $dt->format('m/Y') : $mes;
};

/**
 * Gráfico mensal baseado nos registros já filtrados.
 *
 * Respeita:
 * - Período mensal ou anual;
 * - Unidade selecionada;
 * - Empilhadeira selecionada.
 *
 * Usa a mesma base dos indicadores superiores.
 */
$graficoMensalKg = [];
if ($tipoPeriodo === 'anual') {
    // Consulta anual: janeiro a dezembro.
    for ($i = 0; $i < 12; $i++) {
        $mesChave = $inicio
            ->modify("+{$i} months")
            ->format('Y-m');
        $graficoMensalKg[$mesChave] = 0.0;
    }
} else {
    // Consulta mensal: somente o mês selecionado.
    $graficoMensalKg[$mesSelecionado] = 0.0;
}

/**
 * Soma os KG das O.S. já filtradas.
 */
foreach ($registros as $registro) {
    if ($registro['kg_estimado'] === null) {
        continue;
    }
    $mesRegistro = substr(
        (string) $registro['data_registro'],
        0,
        7
    );
    if (!array_key_exists($mesRegistro, $graficoMensalKg)) {
        continue;
    }
    $graficoMensalKg[$mesRegistro] +=
        (float) $registro['kg_estimado'];
}
$maiorKgMensal = !empty($graficoMensalKg)
    ? max($graficoMensalKg)
    : 0.0;
if ($maiorKgMensal <= 0) {
    $maiorKgMensal = 1;
}

/**
 * Soma os custos individuais das O.S. por mês,
 * preservando o preço histórico de cada abastecimento.
 */
$graficoMensalReais = [];
$maiorCustoMensal = 1.0;

// Inicializa os meses do gráfico.
foreach ($graficoMensalKg as $mes => $kg) {
    $graficoMensalReais[$mes] = null;
}

// Soma os custos das O.S. conforme o preço histórico individual.
foreach ($registros as $registro) {
    $mes = substr($registro['data_registro'], 0, 7);

    if (!array_key_exists($mes, $graficoMensalReais)) {
        continue;
    }

    if ($registro['custo_estimado'] === null) {
        continue;
    }

    $graficoMensalReais[$mes] = ($graficoMensalReais[$mes] ?? 0)
        + (float) $registro['custo_estimado'];
}

// Atualiza a escala do gráfico.
foreach ($graficoMensalReais as $mes => $custo) {
    if ($custo !== null) {
        $graficoMensalReais[$mes] = round($custo, 2);
        $maiorCustoMensal = max($maiorCustoMensal, $custo);
    }
}

// Reutilizado pelo PDF sem imprimir o dashboard.
if (defined('RELATORIO_GAS_DADOS_ONLY') && RELATORIO_GAS_DADOS_ONLY) {
    return;
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Controle mensal de gás — Teste</title>
   <style>

    /* =========================================================
       CONTROLE DE GAS DAS EMPILHADEIRAS — TEMA AZUL NEON
       CSS consolidado: tela, responsividade e impressao.
       Nao modifica consultas, calculos ou estrutura de dados.
       ========================================================= */
    :root {
        color-scheme: dark;
        --azul: #087df5;
        --cinza: #9cb5d1;
        --linha: #1c4f7d;
        --fundo: #051225;
        --painel: #0a2039;
        --texto: #edf5ff;
        --destaque: #32baff;
        --alerta: #ffbb56;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        font-family: 'Segoe UI', Arial, sans-serif;
        background: radial-gradient(ellipse at 50% -20%, #123b69 0%, transparent 51%),
                    linear-gradient(180deg, #031020 0%, #07182d 60%, #041121 100%);
        color: var(--texto);
    }
    main { width: 100%; max-width: 1680px; margin: 0 auto; padding: 24px 30px 52px; }
    .topo { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; margin-bottom: 23px; }
    .eyebrow { font-size: 12px; letter-spacing: 1.4px; color: #8aafd7; font-weight: 800; }
    h1 { font-size: clamp(24px, 2.8vw, 36px); line-height: 1.2; letter-spacing: -.7px; margin: 8px 0; text-shadow: 0 2px 22px #0478ff22; }
    h2 { margin: 0; font-size: 18px; color: #f1f7ff; }
    .sub { margin: 0; color: #a8bfd9; }
    .teste { padding: 9px 13px; border-radius: 8px; white-space: nowrap; background: #302619; border: 1px solid #a16b22; color: #ffd080; font-size: 12px; font-weight: 800; }
    .painel {
        background: linear-gradient(155deg, #0e2845, #071b32 75%);
        border: 1px solid #175789;
        border-radius: 12px;
        box-shadow: 0 10px 28px #00000030, inset 0 1px 0 #89caff0c;
    }
    /* Filtros e preco por KG */
    form.filtros { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 15px; padding: 18px 20px; margin-bottom: 18px; }
    .campo { display: flex; flex: 1; flex-direction: column; gap: 7px; min-width: 175px; }
    .campo label { font-size: 12px; color: #bdd4ee; font-weight: 800; }
    .campo-preco-kg { flex: 0 0 175px; min-width: 175px; max-width: 175px; }
    .campo-preco-kg input { width: 100%; }
    input, select {
        width: 100%; height: 40px; padding: 0 12px;
        border: 1px solid #315b82; border-radius: 7px;
        background: #06182d; color: #f2f8ff; font: inherit;
    }
    input::placeholder { color: #8aa3bd; }
    input:focus-visible, select:focus-visible, button:focus-visible { outline: 2px solid #48c6ff; outline-offset: 2px; }
    button { height: 40px; border: 1px solid #168de9; border-radius: 7px; padding: 0 19px; background: linear-gradient(180deg, #16a1ff, #0065e6); color: #fff; font-weight: 800; cursor: pointer; white-space: nowrap; }
    button:hover { filter: brightness(1.13); }
    .btn-exportar-pdf { border-color: #1689d6; background: #071e37; }
    .btn-exportar-pdf:hover { background: #0c3357; }
    .form-preco-gas { display: flex; justify-content: flex-end; align-items: flex-end; flex-wrap: wrap; gap: 12px; margin-bottom: 14px; }
    /* Indicadores: cinco cards independentes */
    .faixa { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; padding: 0; margin-bottom: 18px; border: 0; box-shadow: none; background: transparent; }
    .faixa .indicador {
        position: relative; min-width: 0; min-height: 112px;
        padding: 19px 12px 15px 57px; border: 1px solid #17669e;
        border-radius: 11px; background: linear-gradient(150deg, #0b2948, #06182c 85%);
        box-shadow: inset 0 1px 0 #8ccaff12, 0 8px 22px #0000001c;
    }
    .faixa .indicador:first-child { padding-left: 57px; }
    .faixa .indicador:last-child { border: 1px solid #17669e; }
    .faixa .indicador::before {
        content: '📋'; position: absolute; left: 13px; top: 19px;
        display: grid; place-items: center; width: 34px; height: 34px;
        font-size: 17px; border: 1px solid #165786; border-radius: 9px;
        background: #0c3b62;
    }
    .faixa .indicador:nth-child(2)::before { content: '🚜'; }
    .faixa .indicador:nth-child(3)::before { content: '⚠️'; background: #352719; border-color: #745126; }
    .faixa .indicador:nth-child(4)::before { content: '⛽'; }
    .faixa .indicador:nth-child(5)::before { content: '💰'; background: #352719; border-color: #745126; }
    .faixa .indicador span { display: block; margin-bottom: 4px; color: #a7c2de; font-size: 11px; line-height: 1.4; }
    .faixa .indicador strong { display: block; margin: 5px 0; font-size: clamp(17px, 1.6vw, 25px); color: #f6fbff; overflow-wrap: anywhere; }
    .faixa .indicador:nth-child(3) strong, .faixa .indicador:nth-child(5) strong { color: var(--alerta); }
    .faixa .indicador:nth-child(4) strong { color: var(--destaque); }
    /* Graficos */
    
        .graficos-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 18px;
        align-items: stretch;
    }

    .grafico-gas {
        position: relative;
        padding: 18px 18px 16px;
        min-width: 0;
        border: 1px solid #d9e4ef;
        border-radius: 12px;
        background: linear-gradient(180deg, #ffffff 0%, #f7fbff 100%);
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
    }

    .grafico-gas h2 {
        margin-bottom: 4px;
    }

    .grafico-titulo-card {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 16px;
        color: #163a5d;
    }

    .grafico-emoji {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border: 1px solid #c8d9ea;
        border-radius: 10px;
        background: linear-gradient(180deg, #eef6ff 0%, #dcecff 100%);
        font-size: 16px;
    }

    .grafico-subtitulo {
        margin: 0 0 14px;
        color: #5d7288;
        font-size: 12px;
        line-height: 1.45;
    }

    .grafico-colunas {
        display: flex;
        align-items: flex-end;
        justify-content: center;
        gap: 18px;
        min-height: 200px;
    }

    .grafico-item {
        display: flex;
        flex: 0 1 160px;
        flex-direction: column;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        min-width: 0;
    }

    .grafico-valor-topo {
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        gap: 4px;
        min-height: 38px;
        color: #163a5d;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
        text-align: center;
    }

    .grafico-coluna-area {
        display: flex;
        align-items: flex-end;
        justify-content: center;
        width: 100%;
        max-width: 92px;
        height: 135px;
        border: 1px solid #dbe5ef;
        border-bottom: 0;
        border-radius: 12px 12px 0 0;
        background: linear-gradient(180deg, #eef5fb 0%, #dfeaf5 100%);
        overflow: hidden;
    }

    .grafico-coluna {
        width: 100%;
        height: 0;
        background: linear-gradient(180deg, #38bdf8 0%, #2563eb 100%);
        border-radius: 10px 10px 0 0;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.35), 0 8px 18px rgba(37, 99, 235, .18);
    }

    .grafico-label {
        color: #163a5d;
        font-size: 11px;
        font-weight: 700;
        text-align: center;
        line-height: 1.35;
    }

    .grafico-financeiro .valor-reais,
    .grafico-gas .valor-reais {
        color: #b45309;
        font-weight: 800;
    }

    .grafico-legenda {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 12px;
        color: #516579;
        font-size: 11px;
        font-weight: 600;
    }

    .legenda-cor {
        display: inline-block;
        width: 10px;
        height: 10px;
        margin-right: 5px;
        border-radius: 999px;
        vertical-align: middle;
    }

    .legenda-kg {
        background: #2563eb;
    }

        .horas-wrap {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 28px;
        flex-wrap: wrap;
        padding: 8px 0 2px;
    }

    .rosca-chart {
        width: 210px;
        height: 210px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        box-shadow: inset 0 0 0 1px rgba(255,255,255,.35);
    }

    .rosca-centro {
        width: 126px;
        height: 126px;
        border-radius: 50%;
        background: linear-gradient(180deg, #ffffff 0%, #eef5fb 100%);
        border: 1px solid #d6e4f0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        box-shadow: inset 0 2px 10px rgba(15, 23, 42, 0.04);
    }

    .rosca-total {
        font-size: 28px;
        line-height: 1;
        color: #163a5d;
    }

    .rosca-subtotal {
        font-size: 12px;
        color: #64748b;
        margin-top: 5px;
    }

    .rosca-legenda {
        display: flex;
        flex-direction: column;
        gap: 12px;
        min-width: 220px;
    }

    .rosca-legenda-item {
        display: grid;
        grid-template-columns: 14px minmax(120px, 1fr) auto auto;
        align-items: center;
        gap: 10px;
        font-size: 12px;
        color: #163a5d;
    }

    .rosca-legenda-cor {
        width: 14px;
        height: 14px;
        border-radius: 4px;
    }

    .rosca-legenda-horas {
        font-weight: 800;
    }

    .rosca-legenda-percentual {
        font-weight: 800;
        color: #2563eb;
    }
    /* Lancamentos e resumo */
    .layout { display: grid; grid-template-columns: minmax(0, 1fr) 245px; align-items: start; gap: 17px; }
    .cabecalho { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 19px 20px 14px; }
    .cabecalho h2 { font-size: 17px; }
    .contagem { color: #99b7d5; font-size: 12px; }
    .rolagem { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; border: 1px solid #254c71; font-size: 13px; }
    th { background: #113452; color: #d6eafd; text-align: left; font-size: 12px; white-space: nowrap; border-right: 1px solid #295375; border-bottom: 1px solid #295375; }
    th, td { padding: 11px 13px; vertical-align: top; border-bottom: 1px solid #254460; border-right: 1px solid #254460; }
    td { color: #daeaff; }
    thead th:last-child, tbody td:last-child { border-right: 0; }
    tbody tr:last-child td { border-bottom: 0; }
    tbody tr:nth-child(even) { background: #0d2741; }
    tbody tr:hover { background: #173b5b; }
    .numero { color: #40bdff; font-weight: 700; }
    
    .linha-descricao td {
        padding: 12px 14px 18px;
        background: #0a2039;
        border-bottom: 3px solid #278de0;
    }

    .descricao-os {
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .descricao-os strong {
        display: block;
        margin-bottom: 5px;
        color: #40bdff;
        font-size: 11px;
    }

    .descricao-texto {
        color: #daeaff;
        font-size: 12px;
        white-space: normal;
    }


    .incerto { color: #ffbf69; font-weight: 700; }
    .resumo { padding-bottom: 8px; }
    .resumo table { font-size: 13px; }
    .resumo td:last-child, .resumo th:last-child { text-align: right; }
    .aviso { margin-top: 15px; color: #9cb6d1; font-size: 12px; line-height: 1.6; }
    .rodape { padding: 14px 20px; background: #102c39; color: #a5e5c5; border-top: 1px solid #26584d; font-size: 13px; font-weight: 650; }
    .vazio { padding: 44px 12px; color: #9cb7d2; text-align: center; }
    /* Tabela de resumo: barras proporcionais opcionais (dependem de HTML com dados reais). */
    .resumo .barra-os { display: inline-block; vertical-align: middle; height: 9px; max-width: 100%; border-radius: 3px; background: linear-gradient(90deg, #0577f1, #2dc2ff); }
    /* Responsividade */
    @media (max-width: 1250px) {
        .faixa { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 1100px) {
        .graficos-grid { grid-template-columns: 1fr; }
        .layout { grid-template-columns: 1fr; }
    }
    @media (max-width: 760px) {
        main { padding: 20px 12px 36px; }
        .topo { flex-direction: column; }
        .faixa { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .faixa .indicador { min-height: 106px; }
        .grafico-gas { padding: 18px 14px; }
        form.filtros { padding: 15px; }
    }
    @media (max-width: 520px) {
        .faixa { grid-template-columns: 1fr; }
        .campo { flex: 1 1 100%; min-width: 100%; }
        .campo-preco-kg { flex: 0 1 175px; min-width: 145px; }
        .form-preco-gas { justify-content: flex-start; }
        form.filtros button { flex: 1; }
        .grafico-valor-topo { font-size: 10px; }
    }

    /* =====================================================
       PDF: sempre claro e legivel (A4 paisagem)
       ===================================================== */
    @media print {
        @page { size: A4 landscape; margin: 8mm 8mm 16mm; }
        :root { color-scheme: light; --azul: #163a5d; --cinza: #526377; --linha: #dfe6ed; --fundo: #ffffff; }
        * { text-shadow: none !important; box-shadow: none !important; }
        body { background: #ffffff !important; color: #17283a !important; font-size: 10px; }
        
        main { width: 100%; max-width: none; margin: 0; padding: 0; }
        form, .teste, .btn-exportar-pdf { display: none !important; }
        .topo { margin-bottom: 10px; }
        .eyebrow, .sub { color: #526377 !important; }
        h1, h2, .cabecalho h2 { color: #17283a !important; }
        h1 { margin: 4px 0; font-size: 22px; }
        .sub { font-size: 11px; }
        .painel, .grafico-gas { background: #ffffff !important; border: 1px solid #dfe6ed !important; border-radius: 5px; }
        .faixa { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 0; padding: 10px 12px; margin-bottom: 10px; background: #fff !important; border: 1px solid #dfe6ed !important; break-inside: avoid; }
        .faixa .indicador { min-height: 0; padding: 0 8px !important; border: 0 !important; border-right: 1px solid #dfe6ed !important; border-radius: 0; background: #fff !important; }
        .faixa .indicador:first-child { padding-left: 0 !important; }
        .faixa .indicador:last-child { border-right: 0 !important; }
        .faixa .indicador::before { content: none !important; display: none !important; }
        .faixa .indicador span { color: #526377 !important; font-size: 9px; }
        .faixa .indicador strong, .faixa .indicador:nth-child(3) strong, .faixa .indicador:nth-child(4) strong, .faixa .indicador:nth-child(5) strong { color: #17283a !important; font-size: 16px; }
        .grafico-gas {
            padding: 10px 12px !important;
            margin-bottom: 8px !important;
            min-height: 0 !important;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .grafico-gas h2 { font-size: 14px; }
        .grafico-titulo-card { font-size: 14px; }
        .grafico-emoji { background: #ffffff !important; border: 0 !important; width: 22px; height: 22px; font-size: 13px; }
        .grafico-subtitulo, .grafico-legenda { color: #526377 !important; font-size: 9px; margin-bottom: 10px; }
        .grafico-valor-topo, .grafico-label { color: #17283a !important; font-size: 9px; }
        .grafico-financeiro .valor-reais { color: #92500b !important; }
        .grafico-coluna-area, .grafico-financeiro .grafico-coluna-area { background: #edf1f5 !important; border-bottom: 1px solid #cad7e2; }
        .grafico-financeiro { overflow: visible !important; }
        .grafico-financeiro .grafico-colunas { min-width: 0 !important; }
        .grafico-coluna, .grafico-financeiro .grafico-coluna { background: #2d779a !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        .layout { display: block; }
        .cabecalho { padding: 9px 12px; }
        .contagem { color: #526377 !important; }
        .rolagem { overflow: visible !important; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 9px; border-color: #d9e2eb !important; }
        th, td { padding: 5px 4px; white-space: normal; overflow-wrap: anywhere; word-break: normal; vertical-align: top; border: 1px solid #d9e2eb !important; }
        th { background: #eff3f7 !important; color: #38506a !important; font-size: 9px; }
        td { background: #ffffff !important; color: #17283a !important; }
        tbody tr:nth-child(even) td { background: #fafbfc !important; }
        .numero { color: #1b4c77 !important; }
        .incerto { color: #8c530d !important; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }

        /* Mantem a O.S. e sua descricao juntas no PDF */
        .grupo-abastecimento {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }

        .grupo-abastecimento tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        /* Separacao clara entre os abastecimentos */
        .grupo-abastecimento .linha-descricao td {
            border-bottom: 3px solid #7898b7 !important;
        }
          
        .linha-descricao td {
            background: #f4f7fb !important;
            padding: 10px 12px 17px !important;
            border-bottom: 3px solid #7898b7 !important;
        }

        .descricao-os {
            line-height: 1.45;
            overflow-wrap: anywhere;
        }

        .descricao-os strong {
            color: #163a5d !important;
            font-size: 9px;
            margin-bottom: 4px;
        }

        .descricao-texto {
            color: #253b52 !important;
            font-size: 9px;
            white-space: normal;
        }



        .resumo { display: none !important; }
        .rodape { padding: 8px 12px; background: #f5f9f7 !important; color: #365e4d !important; border-top: 1px solid #e1ede7; font-size: 10px; }
        .aviso { margin-top: 8px; color: #526377 !important; font-size: 9px; line-height: 1.35; }
        .rolagem {
            max-height: none !important;
            overflow: visible !important;
        }

        /* Graficos organizados em duas colunas no PDF */
        .graficos-grid {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 12px !important;
            margin-bottom: 12px !important;
            align-items: start;
        }

        /* Reduz a altura dos paineis */
        .grafico-gas {
            min-height: 0 !important;
            padding: 12px 14px !important;
            margin-bottom: 0 !important;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        /* Titulos e subtitulos */
        .grafico-gas h2 {
            font-size: 12px !important;
            margin-bottom: 4px !important;
        }

        .grafico-subtitulo {
            font-size: 9px !important;
            line-height: 1.4 !important;
            margin-bottom: 8px !important;
        }

        /* Graficos de barras mais compactos */
        .grafico-colunas {
            min-height: 125px !important;
            gap: 8px !important;
        }

        .grafico-coluna-area,
        .grafico-financeiro .grafico-coluna-area {
            height: 90px !important;
        }

        /* Textos com melhor contraste */
        .grafico-gas,
        .grafico-gas strong,
        .grafico-gas small,
        .grafico-gas .grafico-valor-topo,
        .grafico-gas .grafico-label {
            color: #17283a !important;
        }

        .grafico-gas .grafico-subtitulo,
        .grafico-gas [style*="color:#9cb5d1"] {
            color: #43566b !important;
        }

        .grafico-gas [style*="color:#fff"] {
            color: #17283a !important;
        }

        /* Mantem as cores graficas na impressao */
        .grafico-gas {
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
    }
        @media screen {
        .btn-acao {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 10px;
            font-weight: 700;
            letter-spacing: 0.2px;
            transition: all 0.18s ease;
        }
        .btn-consultar {
            background: linear-gradient(
                180deg,
                #33a8ff 0%,
                #0d86ff 100%
            );
            border: 1px solid #2e9fff;
            color: #ffffff;
            box-shadow:
                0 0 0 1px rgba(255,255,255,0.03) inset,
                0 8px 18px rgba(0, 119, 255, 0.22);
        }
        .btn-consultar:hover {
            transform: translateY(-1px);
            filter: brightness(1.05);
            box-shadow:
                0 0 0 1px rgba(255,255,255,0.05) inset,
                0 10px 22px rgba(0, 119, 255, 0.28);
        }
        .btn-pdf {
            background: linear-gradient(
                180deg,
                #0d2742 0%,
                #0a1c31 100%
            );
            border: 1px solid #2b86d1;
            color: #f4f8ff;
            box-shadow:
                0 0 0 1px rgba(255,255,255,0.03) inset,
                0 8px 18px rgba(0, 0, 0, 0.18);
        }
        .btn-pdf:hover {
            transform: translateY(-1px);
            border-color: #47a8ff;
            color: #ffffff;
            box-shadow:
                0 0 0 1px rgba(255,255,255,0.04) inset,
                0 10px 20px rgba(18, 113, 210, 0.18);
        }
    }

    /* ===========================================
    SCROLL INTERNO — LANÇAMENTOS DE GÁS
    =========================================== */
    @media screen {
        .rolagem {
            max-height: 450px;
            overflow-x: auto;
            overflow-y: auto;
            scrollbar-width: thin;
            scrollbar-color: #278de0 #0a2138;
        }
        .rolagem thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #123653;
        }
        .rolagem::-webkit-scrollbar {
            width: 9px;
            height: 9px;
        }
        .rolagem::-webkit-scrollbar-track {
            background: #0a2138;
        }
        .rolagem::-webkit-scrollbar-thumb {
            background: #278de0;
            border-radius: 8px;
            border: 2px solid #0a2138;
        }
        .rolagem::-webkit-scrollbar-thumb:hover {
            background: #42b6ff;
        }
    }

    /* Ciclos de preço: leitura rápida e abertura do modal de O.S. */
    .ciclos-painel { padding: 20px; margin-bottom: 18px; }
    .ciclos-painel .grafico-subtitulo { margin: 5px 0 18px; }
    .ciclos-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 15px; margin-bottom: 16px; }
    .ciclo-card { display: block; width: 100%; height: auto; min-width: 0; text-align: left; white-space: normal; padding: 16px; border: 1px solid #198ef5; border-radius: 12px; background: linear-gradient(150deg, #0d3158, #081d35); box-shadow: none; }
    .ciclo-card:hover, .ciclo-card:focus-visible { border-color: #54c8ff; background: linear-gradient(150deg, #11436f, #0b2746); filter: none; }
    .ciclo-card.vigente { border-color: #20c78a; background: linear-gradient(150deg, #093a39, #082834); }
    .ciclo-card.vigente:hover, .ciclo-card.vigente:focus-visible { border-color: #57edb1; }
    .ciclo-card-topo, .ciclo-card-linha, .ciclo-card-metricas { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .ciclo-card-topo { margin-bottom: 13px; }
    .ciclo-card-titulo { font-weight: 800; font-size: 16px; }
    .ciclo-status { font-size: 11px; padding: 5px 9px; border-radius: 20px; border: 1px solid #5f7b99; background: #28445e; }
    .ciclo-status.ativo { border-color: #28b77a; background: #0c6046; }
    .ciclo-card-linha { justify-content: flex-start; margin: 6px 0; color: #cce1f6; font-size: 12px; }
    .ciclo-card-periodo { font-weight: 800; font-size: 14px; color: #fff; }
    .ciclo-card-metricas { flex-wrap: wrap; padding-top: 14px; margin-top: 13px; border-top: 1px solid #2c5675; }
    .ciclo-metrica { display: flex; flex-direction: column; gap: 4px; font-size: 12px; color: #adcce7; }
    .ciclo-metrica strong { font-size: 16px; color: #fff; }
    .ciclo-metrica.custo strong { color: #83e4cb; }
    .ciclo-card-dica { display: block; margin-top: 13px; font-size: 11px; color: #68d0ff; }
    @media (max-width: 850px) { .ciclos-cards { grid-template-columns: 1fr; } }
    @media print { .ciclo-card { break-inside: avoid; } .ciclo-card-dica { display: none; } }

    /* Detalhamento dos ciclos: modal de consulta sem alterar os filtros */
    .modal-ciclo-fundo { position: fixed; inset: 0; z-index: 1000; padding: 24px; background: rgba(0, 5, 18, .83); display: none; align-items: center; justify-content: center; }
    .modal-ciclo-fundo.aberto { display: flex; }
    .modal-ciclo-caixa { width: min(1120px, 100%); max-height: 88vh; display: flex; flex-direction: column; overflow: hidden; background: #09223d; border: 1px solid #32baff; border-radius: 12px; box-shadow: 0 20px 70px #0009; }
    .modal-ciclo-topo { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding: 20px; border-bottom: 1px solid #244d72; }
    .modal-ciclo-topo h2 { margin: 0 0 7px; }
    .modal-ciclo-sub { color: #b9d5ed; font-size: 12px; line-height: 1.6; }
    .modal-ciclo-fechar { min-width: 42px; height: 40px; font-size: 22px; padding: 0; }
    .modal-ciclo-resumo { display: flex; flex-wrap: wrap; gap: 14px; padding: 14px 20px; color: #d6edff; border-bottom: 1px solid #244d72; font-size: 13px; }
    .modal-ciclo-resumo strong { color: #32baff; }
    .modal-ciclo-lista { overflow: auto; padding: 0 16px 16px; }
    .modal-ciclo-lista table { margin-top: 14px; }
    body.modal-ciclo-aberto { overflow: hidden; }
    @media print { .modal-ciclo-fundo { display: none !important; } }

    /* ===================================================
    TELA PRINCIPAL — CORES ORIGINAIS DOS GRAFICOS
    Mantem o novo layout e nao interfere no PDF
    =================================================== */
    @media screen {

        .grafico-gas {
            background: linear-gradient(155deg, #0e2845, #071b32 75%);
            border: 1px solid #175789;
            box-shadow: 0 8px 22px rgba(0,0,0,.18);
        }

        .grafico-titulo-card,
        .grafico-gas h2,
        .grafico-label,
        .grafico-valor-topo {
            color: #f1f7ff;
        }

        .grafico-subtitulo,
        .grafico-legenda {
            color: #a1bbd6;
        }

        .grafico-emoji {
            background: #0b3a62;
            border-color: #185a92;
        }

        .grafico-coluna {
            background: linear-gradient(
                180deg,
                #37c5ff 0%,
                #1598fa 50%,
                #0068e9 100%
            );
        }

        .rosca-centro {
            background: #0a2039;
            border-color: #175789;
        }

        .rosca-total,
        .rosca-legenda-item,
        .rosca-legenda-horas,
        .consumo-nome {
            color: #edf5ff;
        }

        .rosca-subtotal,
        .consumo-meta {
            color: #9cb5d1;
        }

        .consumo-item {
            background: #0a2039;
            border-color: #175789;
        }

        .consumo-valor,
        .rosca-legenda-percentual {
            color: #32baff;
        }

        .consumo-barra {
            background: #06182d;
        }

        .consumo-barra-preenchimento {
            background: linear-gradient(90deg, #087df5, #32baff);
        }

        .grafico-financeiro .valor-reais {
            color: #ffbd72;
        }

        .grafico-coluna-area {
            background: #102b46;
            border-color: #254c71;
        }
    }

    /* ============================================================
       AJUSTES EXCLUSIVOS DO PDF
       - Pares de graficos alinhados e compactos
       - Contraste elevado no resumo financeiro e nos graficos
       - Lancamentos iniciam sempre com o titulo e a tabela juntos
       A visualizacao normal (screen) nao e alterada.
       ============================================================ */
    @media print {
        /* Cards de graficos alinhados em pares com alturas iguais */
        .graficos-grid {
            display: grid !important;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
            gap: 10px !important;
            align-items: stretch !important;
            margin: 0 0 10px !important;
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }
        .graficos-grid > .grafico-gas {
            box-sizing: border-box !important;
            width: 100% !important;
            height: 100% !important;
            min-width: 0 !important;
            margin: 0 !important;
            padding: 11px 13px !important;
            border: 1px solid #bccbd9 !important;
            border-radius: 5px !important;
            background: #ffffff !important;
        }
        .grafico-gas h2,
        .grafico-gas .grafico-titulo-card {
            color: #102b45 !important;
            font-size: 12px !important;
            line-height: 1.25 !important;
        }
        .grafico-gas .grafico-subtitulo,
        .grafico-gas .grafico-legenda,
        .grafico-gas .consumo-meta,
        .grafico-gas .rosca-subtotal {
            color: #364c63 !important;
            font-size: 9px !important;
            line-height: 1.35 !important;
        }
        .grafico-gas strong,
        .grafico-gas .consumo-nome,
        .grafico-gas .rosca-total,
        .grafico-gas .rosca-legenda-item,
        .grafico-gas .rosca-legenda-horas,
        .grafico-gas .grafico-label,
        .grafico-gas .grafico-valor-topo {
            color: #102b45 !important;
        }
        .grafico-gas .consumo-valor,
        .grafico-gas .rosca-legenda-percentual {
            color: #075a99 !important;
        }
        .grafico-gas .valor-reais,
        .grafico-financeiro .valor-reais {
            color: #92500b !important;
        }
        /* Rosca e legenda: impedir excesso de altura e sobreposicao */
        .horas-wrap {
            display: flex !important;
            justify-content: flex-start !important;
            align-items: center !important;
            gap: 15px !important;
            flex-wrap: nowrap !important;
            padding: 6px 0 2px !important;
        }
        .rosca-chart {
            width: 145px !important;
            height: 145px !important;
            flex: 0 0 145px !important;
            print-color-adjust: exact !important;
            -webkit-print-color-adjust: exact !important;
        }
        .rosca-centro {
            width: 91px !important;
            height: 91px !important;
            background: #ffffff !important;
            border: 1px solid #d7e2ec !important;
        }
        .rosca-total { font-size: 20px !important; }
        .rosca-subtotal { font-size: 9px !important; }
        .rosca-legenda {
            min-width: 0 !important;
            flex: 1 1 auto !important;
            gap: 6px !important;
        }
        .rosca-legenda-item {
            grid-template-columns: 9px minmax(0, 1fr) auto auto !important;
            gap: 5px !important;
            font-size: 9px !important;
        }
        .rosca-legenda-cor {
            width: 9px !important;
            height: 9px !important;
        }
        /* Barras de consumo compactas e legiveis */
        .consumo-item {
            padding: 7px 9px !important;
            margin: 0 0 7px !important;
            border: 1px solid #d8e2ec !important;
            background: #f7fafd !important;
        }
        .consumo-topo {
            margin-bottom: 5px !important;
            gap: 6px !important;
        }
        .consumo-nome, .consumo-valor { font-size: 9px !important; }
        .consumo-barra {
            height: 9px !important;
            background: #e3edf7 !important;
        }
        .consumo-meta { margin-top: 4px !important; }
        /* Barras verticais uniformes */
        .grafico-colunas {
            min-height: 150px !important;
            align-items: flex-end !important;
            gap: 10px !important;
        }
        .grafico-item {
            flex: 1 1 0 !important;
            max-width: 115px !important;
        }
        .grafico-coluna-area,
        .grafico-financeiro .grafico-coluna-area {
            height: 105px !important;
            max-width: 64px !important;
            background: #e9f0f6 !important;
        }
        .grafico-coluna,
        .grafico-financeiro .grafico-coluna {
            background: #28779d !important;
            print-color-adjust: exact !important;
            -webkit-print-color-adjust: exact !important;
        }
        .grafico-financeiro .grafico-colunas {
            min-width: 0 !important;
        }
        /* Historico de ciclos: nenhuma letra apagada */
        .ciclos-painel,
        .ciclo-card,
        .ciclo-card.vigente {
            background: #ffffff !important;
            color: #17283a !important;
        }
        .ciclo-card,
        .ciclo-card.vigente {
            border: 1px solid #9bb4c7 !important;
            box-shadow: none !important;
        }
        .ciclo-card *,
        .ciclo-card .ciclo-card-titulo,
        .ciclo-card .ciclo-card-linha,
        .ciclo-card .ciclo-card-periodo,
        .ciclo-card .ciclo-card-metricas,
        .ciclo-card .ciclo-metrica,
        .ciclo-card strong,
        .ciclo-card small,
        .ciclo-card span {
            color: #17283a !important;
            opacity: 1 !important;
        }
        .ciclo-status,
        .ciclo-status.ativo {
            color: #16543d !important;
            background: #f0f8f4 !important;
            border-color: #8bb8a2 !important;
        }
        .ciclo-card-metricas {
            border-top-color: #b6c8d7 !important;
        }
        .ciclos-painel .grafico-subtitulo {
            color: #364c63 !important;
        }
        /* LANCAMENTOS: inicio em pagina nova, com titulo e tabela */
        .layout-lancamentos {
            display: block !important;
            break-before: page !important;
            page-break-before: always !important;
        }
        .layout-lancamentos > .painel {
            border: 1px solid #d9e2eb !important;
            background: #ffffff !important;
        }
        .layout-lancamentos .cabecalho {
            break-after: avoid !important;
            page-break-after: avoid !important;
            padding: 9px 12px !important;
        }
        .layout-lancamentos .rolagem {
            break-before: avoid !important;
            page-break-before: avoid !important;
            overflow: visible !important;
        }
        .layout-lancamentos thead {
            display: table-header-group !important;
        }
        .layout-lancamentos .grupo-abastecimento {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }

        /* Aproveitamento vertical da pagina exclusiva dos graficos */
        .graficos-grid {
            grid-auto-rows: minmax(265px, auto) !important;
            align-items: stretch !important;
            gap: 12px !important;
            margin-bottom: 12px !important;
        }
        .graficos-grid > .grafico-gas {
            min-height: 265px !important;
            padding: 15px 17px !important;
        }
        .graficos-grid .grafico-gas h2 {
            font-size: 13px !important;
        }
        .graficos-grid .grafico-gas .grafico-subtitulo {
            font-size: 10px !important;
            margin-bottom: 13px !important;
        }
        .horas-wrap {
            min-height: 190px !important;
            justify-content: center !important;
            gap: 18px !important;
        }
        .rosca-chart {
            width: 185px !important;
            height: 185px !important;
            flex: 0 0 185px !important;
        }
        .rosca-centro {
            width: 115px !important;
            height: 115px !important;
        }
        .rosca-total { font-size: 23px !important; }
        .rosca-legenda-item { font-size: 10px !important; }
        .graficos-grid .grafico-colunas {
            min-height: 196px !important;
        }
        .graficos-grid .grafico-coluna-area,
        .graficos-grid .grafico-financeiro .grafico-coluna-area {
            height: 148px !important;
            max-width: 80px !important;
        }
        .graficos-grid .grafico-valor-topo,
        .graficos-grid .grafico-label {
            font-size: 10px !important;
        }
        .grafico-consumo-hora {
            display: flex !important;
            flex-direction: column !important;
        }
        .grafico-consumo-hora .consumo-lista {
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            flex: 1 1 auto !important;
        }
        .grafico-consumo-hora .consumo-item {
            padding: 10px 11px !important;
        }
        .grafico-consumo-hora .consumo-nome,
        .grafico-consumo-hora .consumo-valor {
            font-size: 10px !important;
        }
        .grafico-consumo-hora .consumo-barra {
            height: 12px !important;
        }
    }


   /* =====================================================
   CARIMBO DE EMISSAO — SOMENTE NO FINAL DO RELATORIO
   ===================================================== */

.carimbo-emissao {
    display: none;
}

@media print {

    /* Area das observacoes na ultima pagina */
    .area-carimbo {
        position: relative !important;
        margin: 4px 0 0 !important;
        padding: 0 !important;
    }

    .area-carimbo .aviso-texto {
        width: calc(100% - 70mm);
        color: #526377 !important;
        font-size: 9px !important;
        line-height: 1.35 !important;
    }

    /* Carimbo posicionado ao lado das observacoes */
    .area-carimbo .carimbo-emissao {
        display: flex !important;
        position: absolute !important;

        top: 0 !important;
        right: 6mm !important;
        bottom: auto !important;
        left: auto !important;

        width: 62mm !important;
        height: 11mm !important;
        min-height: 0 !important;

        margin: 0 !important;
        padding: 1mm 2mm !important;
        box-sizing: border-box !important;

        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 0 !important;

        border: 2px solid #a32626 !important;
        border-radius: 3px !important;

        background: #ffffff !important;
        color: #a32626 !important;

        text-align: center !important;
        transform: none !important;

        z-index: 10;

        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .area-carimbo .carimbo-emissao span {
        display: block !important;
        width: 100% !important;
        text-align: center !important;
        color: #a32626 !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .area-carimbo .carimbo-titulo {
        font-size: 9px !important;
        font-weight: 900 !important;
        line-height: 1.15 !important;
    }

    .area-carimbo .carimbo-data {
        font-size: 8px !important;
        font-weight: 900 !important;
        line-height: 1.15 !important;
    }

    .area-carimbo .carimbo-subtitulo {
        font-size: 6px !important;
        font-weight: 800 !important;
        line-height: 1.15 !important;
    }
}


</style>
</head>
<body>
<main>
    <header class="topo">
        <div>
            <div class="eyebrow">EMPRESA EXEMPLO / RELATÓRIOS</div>
            <h1>Controle Mensal de Gás das Empilhadeiras</h1>
            <p class="sub">Registros de abastecimento · <?= h($formatarMes($mesSelecionado)) ?></p>
        </div>
        <span class="teste">DEMONSTRAÇÃO · DADOS FICTÍCIOS</span>
    </header>
    <form class="painel filtros" method="get">
     
    <div class="campo" style="position:relative;">
        <label>Empilhadeiras</label>

        <details style="position:relative;">
            <summary style="height:40px;padding:10px 12px;background:#06182d;border:1px solid #315b82;border-radius:7px;cursor:pointer;list-style:none;">
                <?= in_array('todas', $empilhadeirasSelecionadas, true)
                    ? 'Todas as empilhadeiras'
                    : count($empilhadeirasSelecionadas) . ' empilhadeira(s) selecionada(s)' ?>
                <span style="float:right;">⌄</span>
            </summary>

            <div style="position:absolute;top:44px;left:0;right:0;z-index:100;background:#0a2039;border:1px solid #315b82;border-radius:8px;padding:12px;box-shadow:0 12px 25px #0008;">
                <small style="display:block;margin-bottom:10px;color:#9cb5d1;">
                    Nenhuma marcada = todas
                </small>

                <?php foreach ($empilhadeirasPermitidas as $opcao): ?>
                    <?php if ($opcao === 'todas') continue; ?>

                    <label style="display:flex;align-items:center;gap:10px;padding:7px 0;cursor:pointer;">
                        <input
                            type="checkbox"
                            name="empilhadeira[]"
                            value="<?= h($opcao) ?>"
                            <?= in_array($opcao, $empilhadeirasSelecionadas, true) ? 'checked' : '' ?>
                            style="width:16px;height:16px;flex-shrink:0;"
                        >
                        <span><?= h($opcao) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </details>
    </div>

        <div
            class="campo"
            id="campo_mes"
            style="<?= $tipoPeriodo === 'anual' ? 'display:none;' : '' ?>"
        >
            <label for="mes">Mês</label>
            <input
                type="month"
                id="mes"
                name="mes"
                value="<?= h($mesSelecionado) ?>"
                <?= $tipoPeriodo === 'mensal' ? 'required' : '' ?>
            >
        </div>
        <div
            class="campo"
            id="campo_ano"
            style="<?= $tipoPeriodo === 'mensal' ? 'display:none;' : '' ?>"
        >
            <label for="ano">Ano</label>
            <input
                type="number"
                id="ano"
                name="ano"
                min="2000"
                max="2100"
                step="1"
                value="<?= h($anoSelecionado) ?>"
                <?= $tipoPeriodo === 'anual' ? 'required' : '' ?>
            >
        </div>
        <div class="campo">
            <label for="unidade">Unidade</label>
            <select id="unidade" name="unidade">
                <option value="todas" <?= $unidade === 'todas' ? 'selected' : '' ?>>Todas as unidades</option>
                <?php foreach (array_slice($unidadesPermitidas, 1) as $opcao): ?>
                    <option value="<?= h($opcao) ?>" <?= $unidade === $opcao ? 'selected' : '' ?>><?= h($opcao) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-acao btn-consultar">
            🔎 Consultar registros
        </button>
        <button
            type="button"
            class="btn-exportar-pdf btn-acao btn-pdf"
            onclick="abrirRelatorioGasPDF()"
        >
            📄 Exportar PDF
        </button>
    </form>
        <?php
        // Identifica a última NF válida para o mês selecionado
        $notaPrecoAtual = null;
        $limitePreco = (new DateTimeImmutable($mesSelecionado . '-01'))
            ->modify('+1 month')
            ->format('Y-m-d');
        foreach ($notasGasHistorico as $nota) {
            if (
                $nota['data_emissao'] < $limitePreco &&
                (float) $nota['preco_kg'] > 0
            ) {
                $notaPrecoAtual = $nota;
            }
        }
        ?>
        <div class="form-preco-gas">
            <div class="campo campo-preco-kg" style="min-width: 230px; max-width: 300px;">
                <label for="preco_gas_atual">
                    <?= $tipoPeriodo === 'anual'
                        ? 'Preço do gás (R$/KG) — variável por mês'
                        : 'Preço do gás (R$/KG) — Nota Fiscal' ?>
                </label>
                <input
                    type="text"
                    id="preco_gas_atual"
                    class="form-control"
                    value="<?= $tipoPeriodo === 'anual'
                        ? 'Conforme NF de cada mês'
                        : ($notaPrecoAtual !== null
                            ? 'R$ ' . number_format((float) $notaPrecoAtual['preco_kg'], 4, ',', '.')
                            : 'Sem NF de referência') ?>"
                    readonly
                    style="cursor: not-allowed; color: #32baff; font-weight: bold;"
                >
                <?php if ($tipoPeriodo === 'mensal' && $notaPrecoAtual !== null): ?>
                    <small style="color: #9cb5d1; font-size: 11px;">
                        NF <?= h($notaPrecoAtual['numero_nf']) ?>
                        • <?= date('d/m/Y H:i', strtotime($notaPrecoAtual['data_emissao'])) ?>
                    </small>
                <?php endif; ?>
            </div>
        </div>
                 
        <?php
        // Apresentação dos ciclos: mantém o agrupamento financeiro já calculado.
        $notasVigencia = array_values($notasGasHistorico);
        $ciclosExibidos = [];

        foreach ($notasVigencia as $indice => $nota) {
            $idCiclo = (int) $nota['id'];
            $ciclo = $ciclosGas[$idCiclo] ?? null;

            if (!$ciclo || $ciclo['total_os'] === 0) {
                continue;
            }

            $fimVigencia = isset($notasVigencia[$indice + 1])
                ? ($notasVigencia[$indice + 1]['inicio_vigencia']
                    ?: $notasVigencia[$indice + 1]['data_emissao'] . ' 00:00:00')
                : null;

            
                /* Limita a apresentação ao período consultado */
                $inicioReal = substr($ciclo['inicio_vigencia'], 0, 10);

                $inicioExibicao = $tipoPeriodo === 'mensal'
                    ? max($inicioReal, $dataInicio)
                    : $inicioReal;

                $inicioDia = date('d/m/Y', strtotime($inicioExibicao));

                $fimDia = $fimVigencia !== null
                    ? date(
                        'd/m/Y',
                        strtotime($fimVigencia) -
                        (substr($fimVigencia, 11, 8) === '00:00:00' ? 1 : 0)
                    )
                    : null;

                /* Fechamento visual dos meses já encerrados */
                if (
                    $tipoPeriodo === 'mensal' &&
                    $fim <= new DateTimeImmutable('today')
                ) {
                    $ultimoDiaMes = $fim->modify('-1 day')->format('Y-m-d');

                    $fimRealCiclo = $fimVigencia !== null
                        ? date(
                            'Y-m-d',
                            strtotime($fimVigencia) -
                            (substr($fimVigencia, 11, 8) === '00:00:00' ? 1 : 0)
                        )
                        : $ultimoDiaMes;

                    $fimDia = date(
                        'd/m/Y',
                        strtotime(min($fimRealCiclo, $ultimoDiaMes))
                    );
                }


            $ciclosExibidos[] = [
                'id' => $idCiclo,
                'ciclo' => $ciclo,
                'fim_vigencia' => $fimVigencia,
                'periodo' => $fimDia !== null
                    ? $inicioDia . ' até ' . $fimDia
                    : 'A partir de ' . $inicioDia,
                'vigencia_modal' => date('d/m/Y H:i', strtotime($ciclo['inicio_vigencia']))
                    . ($fimVigencia !== null
                        ? ' até ' . date('d/m/Y H:i', strtotime($fimVigencia)) . ' (exclusivo)'
                        : ' em diante')
            ];
        }
        ?>

        <section class="painel ciclos-painel" aria-label="Histórico de Ciclos de Abastecimento">
            <h2>📋 Histórico de Ciclos de Abastecimento</h2>
            <p class="grafico-subtitulo">
                Cada ciclo utiliza o preço vigente na data da O.S.; os totais abaixo consideram apenas o período filtrado.
            </p>

            <?php if ($ciclosExibidos): ?>
                <div class="ciclos-cards">
                    <?php foreach ($ciclosExibidos as $posicao => $item): ?>
                        <?php
                        $ciclo = $item['ciclo'];
                        $vigente = $item['fim_vigencia'] === null;
                        ?>
                        <button
                            type="button"
                            class="ciclo-card <?= $vigente ? 'vigente' : '' ?>"
                            data-ciclo-id="<?= (int) $item['id'] ?>"
                            data-nf="<?= h($ciclo['numero_nf']) ?>"
                            data-preco="<?= number_format($ciclo['preco_kg'], 4, ',', '.') ?>"
                            data-vigencia="<?= h($item['vigencia_modal']) ?>"
                            data-total-os="<?= (int) $ciclo['total_os'] ?>"
                            data-total-kg="<?= number_format($ciclo['kg_estimados'], 2, ',', '.') ?>"
                            data-total-custo="<?= number_format($ciclo['custo_estimado'], 2, ',', '.') ?>"
                            aria-label="Ver <?= (int) $ciclo['total_os'] ?> O.S. vinculadas à NF <?= h($ciclo['numero_nf']) ?>"
                        >
                            <span class="ciclo-card-topo">
                                <span class="ciclo-card-titulo">
                                    Ciclo <?= $posicao + 1 ?> — <?= $vigente ? 'Preço vigente no período' : 'Preço anterior' ?>
                                </span>
                                <span class="ciclo-status <?= $vigente ? 'ativo' : '' ?>">
                                    <?= $vigente ? 'Em vigor no período' : 'Encerrado' ?>
                                </span>
                            </span>
                                                    
                            <span class="ciclo-card-linha">NF <?= h($ciclo['numero_nf']) ?></span>
                            <span class="ciclo-card-linha">Período em que o preço foi aplicado:</span>
                            <span class="ciclo-card-periodo"><?= h($item['periodo']) ?></span>

                            <?php if (in_array('todas', $empilhadeirasSelecionadas, true)): ?>

                                <!-- VISUAL ORIGINAL: TODAS AS EMPILHADEIRAS -->
                                <span class="ciclo-card-metricas">
                                    <span>
                                        <small>Preço por KG</small>
                                        <strong>R$ <?= number_format($ciclo['preco_kg'], 4, ',', '.') ?></strong>
                                    </span>
                                    <span>
                                        <small>O.S. vinculadas</small>
                                        <strong><?= (int) $ciclo['total_os'] ?></strong>
                                    </span>
                                    <span>
                                        <small>KG estimados</small>
                                        <strong><?= number_format($ciclo['kg_estimados'], 2, ',', '.') ?> kg</strong>
                                    </span>
                                    <span>
                                        <small>Custo no período</small>
                                        <strong>R$ <?= number_format($ciclo['custo_estimado'], 2, ',', '.') ?></strong>
                                    </span>
                                </span>

                            <?php else: ?>

                                <!-- VISUAL DETALHADO: EMPILHADEIRAS SELECIONADAS -->
                                <div style="margin-top:14px;border-top:1px solid #2c5675;padding-top:12px;">
                                    <div style="margin-bottom:12px;font-size:12px;color:#adcce7;">
                                        Preço por KG:
                                        <strong style="color:#fff;font-size:15px;">
                                            R$ <?= number_format($ciclo['preco_kg'], 4, ',', '.') ?>
                                        </strong>
                                    </div>

                                    <div style="display:grid;grid-template-columns:2fr 0.6fr 1fr 1.2fr;gap:8px;font-size:11px;color:#adcce7;font-weight:700;margin-bottom:8px;">
                                        <span>Empilhadeira</span>
                                        <span>O.S.</span>
                                        <span>KG estimados</span>
                                        <span>Custo</span>
                                    </div>

                                    <?php foreach ($ciclo['empilhadeiras'] as $nome => $dados): ?>
                                        <div style="display:grid;grid-template-columns:2fr 0.6fr 1fr 1.2fr;gap:8px;padding:9px 0;border-top:1px solid #244d72;font-size:12px;align-items:center;">
                                            <strong><?= h($nome) ?></strong>
                                            <strong><?= (int) $dados['total_os'] ?></strong>
                                            <strong><?= number_format($dados['kg_estimados'], 2, ',', '.') ?> kg</strong>
                                            <strong style="color:#83e4cb;">
                                                R$ <?= number_format($dados['custo_estimado'], 2, ',', '.') ?>
                                            </strong>
                                        </div>
                                    <?php endforeach; ?>

                                    <div style="display:grid;grid-template-columns:2fr 0.6fr 1fr 1.2fr;gap:8px;padding:12px 8px;margin-top:6px;background:#123f63;border:1px solid #278de0;border-radius:7px;font-size:12px;align-items:center;">
                                        <strong>Total do ciclo</strong>
                                        <strong><?= (int) $ciclo['total_os'] ?></strong>
                                        <strong><?= number_format($ciclo['kg_estimados'], 2, ',', '.') ?> kg</strong>
                                        <strong style="color:#32baff;">
                                            R$ <?= number_format($ciclo['custo_estimado'], 2, ',', '.') ?>
                                        </strong>
                                    </div>
                                </div>

                            <?php endif; ?>

                            <span class="ciclo-card-dica">
                                Clique para consultar as O.S. e os abastecimentos deste ciclo
                            </span>
                            </button>

                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="grafico-subtitulo">Nenhum ciclo com O.S. encontrado nos filtros selecionados.</p>
            <?php endif; ?>

        </section>

        <section class="painel faixa" aria-label="Resumo do período">
            <div class="indicador">
                <span>O.S. com checklist de gás</span>
                <strong><?= h($total) ?></strong>
            </div>
            <div class="indicador">
                <span>Com empilhadeira identificada no texto</span>
                <strong><?= h($identificados) ?></strong>
            </div>
            <div class="indicador">
                <span>Sem identificação no texto</span>
                <strong><?= h($naoIdentificados) ?></strong>
            </div>
            <div class="indicador">
                <span>KG estimados no período</span>
                <strong>
                    <?= number_format($totalKgEstimado, 2, ',', '.') ?> KG
                </strong>
                <span>
                    <?= h($totalComCalculo) ?> calculadas |
                    <?= h($totalSemCalculo) ?> sem cálculo
                </span>
            </div>
        <div class="indicador indicador-financeiro">
            <span>Custo estimado do gás no período</span>
            <strong id="valor-custo-estimado">
                <?php if ($totalComCusto > 0): ?>
                    R$ <?= number_format($totalCustoEstimado, 2, ',', '.') ?>
                <?php else: ?>
                    R$ —
                <?php endif; ?>
            </strong>
            <span>
                <?php if ($totalSemCusto > 0): ?>
                    <?= h($totalSemCusto) ?> O.S. sem custo calculado
                <?php else: ?>
                    Todas as O.S. com custo calculado
                <?php endif; ?>
            </span>
        </div>
    </section>
    <?php
    $maiorKgGrafico = $graficoEmpilhadeiras ? max($graficoEmpilhadeiras) : 0;
    if ($maiorKgGrafico <= 0) {
        $maiorKgGrafico = 1;
    }
    ?>

    <div class="graficos-grid">

    <!-- GRÁFICO DE ROSCA — HORAS TRABALHADAS -->
    <section class="painel grafico-gas" style="margin-bottom: 18px;">
        <h2 class="grafico-titulo-card">
            <span class="grafico-emoji">⏱️</span>
            <span>Horas trabalhadas por empilhadeira</span>
        </h2>
        <p class="grafico-subtitulo">
            Participação percentual e horas de operação no período selecionado.
        </p>
        <?php if ($totalHoras > 0): ?>
            <?php
           // Paleta de cores para o gráfico de horímetro.
           $paletaHorimetro = [
                '#2563eb',
                '#0ea5e9',
                '#14b8a6',
                '#7c3aed',
                '#f59e0b',
                '#ef4444',
                '#06b6d4',
                '#84cc16'
            ];
            // Associa automaticamente uma cor a cada empilhadeira.
            $coresHorimetro = [];
            foreach (array_keys($horasEmpilhadeiras) as $indice => $nome) {
                $coresHorimetro[$nome] = $paletaHorimetro[
                    $indice % count($paletaHorimetro)
                ];
            }
            $fatias = [];
            $acumulado = 0;
            foreach ($horasEmpilhadeiras as $nome => $horas) {
                if ($horas <= 0) {
                    continue;
                }
                $inicioFatia = $acumulado;
                $acumulado += ($horas / $totalHoras) * 100;
                $fatias[] = sprintf(
                    '%s %.4f%% %.4f%%',
                    $coresHorimetro[$nome],
                    $inicioFatia,
                    $acumulado
                );
            }
            $gradienteRosca = implode(', ', $fatias);
            ?>
           <div class="horas-wrap">
                <div
                    class="rosca-chart"
                    style="background: conic-gradient(<?= h($gradienteRosca) ?>);"
                >
                    <div class="rosca-centro">
                        <strong class="rosca-total">
                            <?= number_format($totalHoras, 1, ',', '.') ?> h
                        </strong>
                        <span class="rosca-subtotal">Total de horas</span>
                    </div>
                </div>

                <div class="rosca-legenda">
                    <?php foreach ($horasEmpilhadeiras as $nome => $horas): ?>
                        <div class="rosca-legenda-item">
                            <span
                                class="rosca-legenda-cor"
                                style="background:<?= h($coresHorimetro[$nome]) ?>;"
                            ></span>
                            <span><?= h($nome) ?></span>
                            <strong class="rosca-legenda-horas">
                                <?= number_format($horas, 1, ',', '.') ?> h
                            </strong>
                            <strong class="rosca-legenda-percentual">
                                <?= number_format($percentuaisHorimetro[$nome], 1, ',', '.') ?>%
                            </strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="vazio">
                Aguardando pelo menos duas leituras válidas de horímetro
                da mesma empilhadeira.
            </div>
        <?php endif; ?>
    </section>

    <section class="painel grafico-gas grafico-consumo-hora">
        <h2 class="grafico-titulo-card">
            <span class="grafico-emoji">⛽</span>
            <span>Consumo estimado por hora (KG/h)</span>
        </h2>
        <p class="grafico-subtitulo">
            Comparativo de consumo estimado por empilhadeira.
        </p>

        <div class="consumo-lista">
        <?php foreach ($consumoKgPorHora as $nome => $dados): ?>
            <div style="margin-bottom:22px;">
                <div style="display:flex;justify-content:space-between;gap:10px;margin-bottom:8px;">
                    <strong><?= h($nome) ?></strong>
                    <strong style="color:#32baff;">
                        <?= $dados['kg_hora'] !== null
                            ? number_format($dados['kg_hora'], 3, ',', '.') . ' kg/h'
                            : 'Não calculado' ?>
                    </strong>
                </div>

                <?php if ($dados['kg_hora'] !== null): ?>
                    <div style="height:16px;background:#06182d;border-radius:8px;overflow:hidden;">
                        <div style="
                            height:100%;
                            width:<?= min(100, $dados['kg_hora'] / max(0.001, max(array_column($consumoKgPorHora, 'kg_hora'))) * 100) ?>%;
                            background:linear-gradient(90deg,#087df5,#32baff);
                            border-radius:8px;
                        "></div>
                    </div>
                <?php endif; ?>

                <small style="color:#9cb5d1;">
                    <?= number_format($dados['kg'], 2, ',', '.') ?> kg estimados
                    • <?= number_format($dados['horas'], 1, ',', '.') ?> horas
                </small>
            </div>
        <?php endforeach; ?>
        </div>
    </section>
    </div>

    <div class="graficos-grid">
        <!-- GRÁFICO 1: ABASTECIMENTO POR EMPILHADEIRA -->
        <section class="painel grafico-gas">
            <h2 class="grafico-titulo-card">
                <span class="grafico-emoji">📦</span>
                <span>Abastecimento estimado por empilhadeira</span>
            </h2>
            <p class="grafico-subtitulo">
                KG estimados por empilhadeira no período selecionado.
            </p>
            <div class="grafico-colunas">
                <?php foreach ($graficoEmpilhadeiras as $nome => $kg): ?>
                    <?php
                    $percentual = ($kg / $maiorKgGrafico) * 100;
                    ?>
                    <div class="grafico-item">
                        <div class="grafico-valor-topo">
                            <span>
                                <?= number_format($kg, 2, ',', '.') ?> KG
                            </span>
                            <?php if ($precoKgManual !== null): ?>
                                <span class="valor-reais">
                                    R$ <?= number_format(
                                        $kg * $precoKgManual,
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="grafico-coluna-area">
                            <div
                                class="grafico-coluna"
                                style="height: <?= number_format($percentual, 2, '.', '') ?>%;"
                            ></div>
                        </div>
                        <div class="grafico-label">
                            <?= h($nome) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <!-- GRÁFICO 2: CONSUMO E CUSTO MENSAL -->
        <section class="painel grafico-gas grafico-financeiro">
            <h2 class="grafico-titulo-card">
                <span class="grafico-emoji">📈</span>
                <span>Gasto mensal de gás (KG e R$)</span>
            </h2>
            <p class="grafico-subtitulo">
                Comparativo mensal de KG e custo estimado.
                Os valores em R$ são a soma dos custos das O.S., com o preço vigente em cada abastecimento.
            </p>
            <div class="grafico-legenda">
                <span>
                    <span class="legenda-cor legenda-kg"></span>
                    KG estimados
                </span>
            </div>
            <div class="grafico-colunas">
                <?php foreach ($graficoMensalKg as $mes => $kg): ?>
                    <?php
                    $percentualKg = ($kg / $maiorKgMensal) * 100;
                    $custoMes = $graficoMensalReais[$mes];
                    $percentualReais = $custoMes !== null
                        ? ($custoMes / $maiorCustoMensal) * 100
                        : 0;
                    ?>
                    <div class="grafico-item">
                        <div class="grafico-valor-topo">
                            <span>
                                <?= number_format($kg, 2, ',', '.') ?> KG
                            </span>
                            <?php if ($custoMes !== null): ?>
                                <span class="valor-reais">
                                    R$ <?= number_format(
                                        $custoMes,
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="grafico-coluna-area">
                            <div
                                class="grafico-coluna coluna-kg"
                                style="height: <?= number_format(
                                    $percentualKg,
                                    2,
                                    '.',
                                    ''
                                ) ?>%;"
                            ></div>
                        </div>
                        <div class="grafico-label">
                            <?= h($formatarMes($mes)) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
    <div class="layout layout-lancamentos">
        <section class="painel">
            <div class="cabecalho">
                <h2>Lançamentos do mês</h2>
                <span class="contagem">
                    <?= h($total) ?> O.S. encontradas
                </span>
            </div>
            <div class="rolagem">
                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>O.S.</th>
                            <th>Unidade</th>
                            <th>Empilhadeira*</th>
                            <th>Técnico</th>
                            <th>Antes</th>
                            <th>Depois</th>
                            <th>KG estimados</th>
                            <th>Preço/KG</th>
                            <th>Custo estimado</th>
                        </tr>
                    </thead>
                          <?php if (!$registros): ?>
                            <tbody>
                            <tr>
                                <td colspan="10" class="vazio">
                                    Nenhum registro com checklist de
                                    Abastecimento Gás neste período.
                                </td>
                            </tr>
                            <?php endif; ?>
                            </tbody>
                            <?php foreach ($registros as $registro): ?>
                                <tbody class="grupo-abastecimento">
                                    <tr>
                                <td>
                                    <?= h(
                                        $registro['data_registro']
                                            ? date(
                                                'd/m/Y',
                                                strtotime($registro['data_registro'])
                                            )
                                            : '—'
                                    ) ?>
                                </td>
                                <td>
                                    <span class="numero">
                                        <?= h($registro['id']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?= h($registro['unidade']) ?>
                                </td>
                                <td class="<?= $registro['empilhadeira'] === 'Não identificada' ? 'incerto' : '' ?>">
                                    <?= h($registro['empilhadeira']) ?>
                                </td>
                                <td>
                                    <?= h($registro['tecnico']) ?>
                                </td>
                                <td>
                                    <?= h($registro['nivel_gas_antes'] ?: '—') ?>
                                </td>
                                <td>
                                    <?= h($registro['nivel_gas_depois'] ?: '—') ?>
                                </td>
                                <td>
                                    <?php if ($registro['kg_estimado'] !== null): ?>
                                        <strong>
                                            <?= number_format(
                                                $registro['kg_estimado'],
                                                2,
                                                ',',
                                                '.'
                                            ) ?> KG
                                        </strong>
                                    <?php else: ?>
                                        <span class="incerto">
                                            Não calculado
                                        </span>
                                    <?php endif; ?>
                                </td>

                                    <td>
                                        <?= $registro['preco_kg'] !== null
                                            ? 'R$ ' . number_format($registro['preco_kg'], 4, ',', '.')
                                            : '—' ?>
                                    </td>
                                    <td>
                                        <?= $registro['custo_estimado'] !== null
                                            ? 'R$ ' . number_format($registro['custo_estimado'], 2, ',', '.')
                                            : 'Não calculado' ?>
                                    </td>

                               </tr>

                               <tr class="linha-descricao">
                                    <td colspan="10">
                                        <div class="descricao-os">
                                            <strong>
                                                DESCRIÇÃO DO ABASTECIMENTO — O.S. <?= h($registro['id']) ?>
                                            </strong>

                                            <div class="descricao-texto">
                                                <?= nl2br(h($registro['relatorio_final'] ?: '—')) ?>
                                            </div>
                                        </div>
                                        </td>
                                    </tr>

                                        </tbody>
                                    <?php endforeach; ?>
                </table>
            </div>
            <div class="rodape">
                Total de O.S. no período:
                <?= h($total) ?>
                <div style="margin-top: 5px; font-size: 11px; font-weight: 400;">
                    Os KG apresentados são estimativas teóricas
                    baseadas nas leituras do indicador e na capacidade
                    de 20 KG por cilindro, sem validação por pesagem.
                </div>
            </div>
        </section>
        <aside class="painel resumo">
            <div class="cabecalho"><h2>Resumo por mês</h2></div>
            <table>
                <thead><tr><th>Mês/Ano</th><th>O.S.</th></tr></thead>
                <tbody>
                <?php foreach ($historico as $mes): ?>
                    <tr><td><?= h($formatarMes($mes['mes'])) ?></td><td><?= h($mes['total']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$historico): ?><tr><td colspan="2">Sem registros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </aside>
    </div>
    <div class="aviso area-carimbo">
    <div class="aviso-texto">
        * A empilhadeira é inferida da descrição digitada pelo técnico e precisa de validação. Cada linha é uma O.S. que possui o checklist “Abastecimento Gás”, não necessariamente um abastecimento confirmado. KG e custos são estimativas.
    </div>

    <div class="carimbo-emissao" aria-label="Data e hora de emissao do PDF">
        <span class="carimbo-titulo">DOCUMENTO EMITIDO</span>
        <span class="carimbo-data" id="dataHoraEmissao">Emissão: —</span>
        <span class="carimbo-subtitulo">
            EMPRESA EXEMPLO | RELATÓRIO DE GÁS
        </span>
    </div>
</div>

</main>

<!-- Modal de O.S. vinculadas ao ciclo: os registros já pertencem ao período/unidade/empilhadeira filtrados -->
<div id="modalCiclo" class="modal-ciclo-fundo" aria-hidden="true">
    <div class="modal-ciclo-caixa" role="dialog" aria-modal="true" aria-labelledby="modalCicloTitulo">
        <div class="modal-ciclo-topo">
            <div>
                <h2 id="modalCicloTitulo">O.S. vinculadas ao ciclo</h2>
                <div id="modalCicloSubtitulo" class="modal-ciclo-sub"></div>
            </div>
            <button type="button" id="fecharModalCiclo" class="modal-ciclo-fechar" aria-label="Fechar janela">×</button>
        </div>
        <div class="modal-ciclo-resumo">
            <span>O.S.: <strong id="modalCicloTotalOs"></strong></span>
            <span>KG estimados: <strong id="modalCicloTotalKg"></strong></span>
            <span>Custo estimado: <strong id="modalCicloTotalCusto"></strong></span>
        </div>
        <div class="modal-ciclo-lista">
            <table>
                <thead><tr><th>Data / Hora</th><th>O.S.</th><th>Unidade</th><th>Empilhadeira</th><th>Antes</th><th>Depois</th><th>KG estimados</th><th>Preço/KG</th><th>Custo estimado</th></tr></thead>
                <tbody>
                <?php foreach ($registros as $registro): ?>
                    <?php if ($registro['nota_fiscal_id'] === null) continue; ?>
                    <tr class="modal-ciclo-os" data-ciclo-id="<?= (int) $registro['nota_fiscal_id'] ?>" hidden>
                        <td><?= date('d/m/Y H:i', strtotime($registro['data_registro'])) ?></td>
                        <td><?= h($registro['id']) ?></td>
                        <td><?= h($registro['unidade']) ?></td>
                        <td><?= h($registro['empilhadeira']) ?></td>
                        <td><?= h($registro['nivel_gas_antes'] ?: '—') ?></td>
                        <td><?= h($registro['nivel_gas_depois'] ?: '—') ?></td>
                        <td><?= $registro['kg_estimado'] !== null ? number_format($registro['kg_estimado'], 2, ',', '.') . ' kg' : 'Não calculado' ?></td>
                        <td><?= $registro['preco_kg'] !== null ? 'R$ ' . number_format($registro['preco_kg'], 4, ',', '.') : '—' ?></td>
                        <td><?= $registro['custo_estimado'] !== null ? 'R$ ' . number_format($registro['custo_estimado'], 2, ',', '.') : 'Não calculado' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function abrirRelatorioGasPDF() {
    const form = document.querySelector('form.filtros');
    if (!form) return;
    const parametros = new URLSearchParams(new FormData(form));
    // Manter filtros da página ativa, inclusive período e empilhadeiras.
    const tipo = document.getElementById('tipo_periodo');
    if (tipo) parametros.set('tipo_periodo', tipo.value);
    const destino = 'relatorio_gas_pdf.php?' + parametros.toString();
    window.open(destino, '_blank', 'noopener');
}
// O carimbo representa o instante em que o usuario inicia a impressao/exportacao.
function atualizarCarimboEmissao() {
    const elemento = document.getElementById('dataHoraEmissao');
    if (!elemento) return;
    const dataHora = new Intl.DateTimeFormat('pt-BR', {
        timeZone: 'America/Sao_Paulo',
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
        hourCycle: 'h23'
    }).format(new Date());
    elemento.textContent = 'Emitido em: ' + dataHora.replace(', ', ' às ');
}
window.addEventListener('beforeprint', atualizarCarimboEmissao);

function alternarPeriodo() {
    const seletor = document.getElementById('tipo_periodo');
    if (!seletor) return;
    const tipo = seletor.value;
    const campoMes = document.getElementById('campo_mes');
    const campoAno = document.getElementById('campo_ano');
    const inputMes = document.getElementById('mes');
    const inputAno = document.getElementById('ano');
    const anual = tipo === 'anual';
    campoMes.style.display = anual ? 'none' : '';
    campoAno.style.display = anual ? '' : 'none';
    inputMes.required = !anual;
    inputAno.required = anual;
    inputMes.disabled = anual;
    inputAno.disabled = !anual;
}
document.addEventListener('DOMContentLoaded', alternarPeriodo);
const campoPrecoGas = document.getElementById('preco_kg');
const valorCustoEstimado = document.getElementById('valor-custo-estimado');
if (campoPrecoGas && valorCustoEstimado) {
    campoPrecoGas.addEventListener('input', function () {
        if (this.value.trim() === '') {
            valorCustoEstimado.textContent = 'R$ —';
        }
    });
}

// Exibe apenas as O.S. do ciclo clicado, sem recalcular valores nem mudar filtros.
(function () {
    const modal = document.getElementById('modalCiclo');
    const fechar = document.getElementById('fecharModalCiclo');
    const linhasOS = Array.from(document.querySelectorAll('.modal-ciclo-os'));
    let origem = null;
    function abrirCiclo(linha) {
        origem = linha;
        const id = linha.dataset.cicloId;
        document.getElementById('modalCicloTitulo').textContent = 'O.S. vinculadas — NF ' + linha.dataset.nf;
        document.getElementById('modalCicloSubtitulo').textContent = 'Vigência: ' + linha.dataset.vigencia + ' | Preço: R$ ' + linha.dataset.preco + '/kg';
        document.getElementById('modalCicloTotalOs').textContent = linha.dataset.totalOs;
        document.getElementById('modalCicloTotalKg').textContent = linha.dataset.totalKg + ' kg';
        document.getElementById('modalCicloTotalCusto').textContent = 'R$ ' + linha.dataset.totalCusto;
        linhasOS.forEach(os => { os.hidden = os.dataset.cicloId !== id; });
        modal.classList.add('aberto');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-ciclo-aberto');
        fechar.focus();
    }
    function fecharCiclo() {
        modal.classList.remove('aberto');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-ciclo-aberto');
        if (origem) origem.focus();
    }
    // Cada card já contém os dados do ciclo e abre seu modal diretamente.
    document.querySelectorAll('.ciclo-card[data-ciclo-id]').forEach(card => {
        card.addEventListener('click', () => abrirCiclo(card));
    });
    fechar.addEventListener('click', fecharCiclo);
    modal.addEventListener('click', event => { if (event.target === modal) fecharCiclo(); });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && modal.classList.contains('aberto')) fecharCiclo();
    });
})();
</script>
</body>
</html>
