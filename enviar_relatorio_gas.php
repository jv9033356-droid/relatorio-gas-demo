<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Central de Envio | Relatórios de Gás</title>
<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: 'Segoe UI', Arial, sans-serif;
    color: #edf5ff;
    background: linear-gradient(145deg, #031020, #0b2745);
    min-height: 100vh;
}

main {
    max-width: 980px;
    margin: 40px auto;
    padding: 0 20px;
}

h1 { margin: 0 0 8px; font-size: 28px; }
h2 { margin: 0 0 18px; font-size: 17px; }
p { color: #a8bfd9; line-height: 1.5; }

.card {
    background: #0b223b;
    border: 1px solid #205989;
    border-radius: 13px;
    padding: 24px;
    margin-top: 20px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.campo { margin-bottom: 18px; }

label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 8px;
}

input, select, textarea {
    width: 100%;
    background: #06182d;
    border: 1px solid #315b82;
    border-radius: 8px;
    padding: 12px;
    color: white;
    font: inherit;
}

textarea { min-height: 90px; resize: vertical; }

.flags {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.flag {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px;
    background: #102e4c;
    border: 1px solid #254f75;
    border-radius: 8px;
    margin: 0;
    cursor: pointer;
}

.flag input { width: auto; accent-color: #1598fa; }

button {
    padding: 13px 20px;
    border: 0;
    border-radius: 8px;
    background: linear-gradient(180deg, #28acff, #0874ed);
    color: white;
    font-weight: 800;
    cursor: pointer;
}

button:disabled {
    opacity: .45;
    cursor: not-allowed;
}

.acoes {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 22px;
}

.aviso {
    color: #ffcc83;
    font-size: 12px;
}

#resumo {
    margin-top: 16px;
    padding: 16px;
    border: 1px solid #315b82;
    border-radius: 8px;
    background: #06182d;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

@media (max-width: 650px) {
    .grid, .flags { grid-template-columns: 1fr; }
    main { margin-top: 20px; }
    .card { padding: 18px; }
}
</style>
</head>
<body>

<main>
    <header>
        <p>EMPRESA EXEMPLO / RELATÓRIOS</p>
        <h1>📨 Central de Envio de Relatórios</h1>
        <p>Configure as informações que o destinatário poderá receber.</p>
    </header>

    <form id="formEnvio" onsubmit="event.preventDefault();">
        <section class="card">
            <h2>📅 Relatório selecionado</h2>

            <div class="grid">
                <div class="campo">
                    <label for="mes">Mês de referência</label>
                    <input type="month" id="mes" required>
                </div>

                <div class="campo">
                    <label for="unidade">Unidade</label>
                    <select id="unidade">
                        <option value="todas">Todas as unidades</option>
                        <option value="Filial Centro">Filial Centro</option>
                        <option value="Filial Norte">Filial Norte</option>
                        <option value="FILIAL SUL">FILIAL SUL</option>
                    </select>
                </div>
            </div>
        </section>

        <section class="card">
            <h2>👤 Destinatário</h2>

            <div class="grid">
                <div class="campo">
                    <label for="canal">Forma de envio</label>
                    <select id="canal" onchange="alternarCanal()">
                        <option value="email">E-mail</option>
                        <option value="whatsapp">WhatsApp</option>
                    </select>
                </div>

                <div class="campo">
                    <label for="destinatario" id="rotuloDestino">
                        E-mail do destinatário
                    </label>
                    <input type="email" id="destinatario"
                           placeholder="destinatario@empresa.com.br">
                </div>
            </div>

            <div class="campo">
                <label for="mensagem">Mensagem</label>
                <textarea id="mensagem">Segue o relatório mensal de abastecimento de gás.</textarea>
            </div>
        </section>

        <section class="card">
            <h2>🔐 Informações permitidas no relatório</h2>

            <div class="flags">
                <label class="flag">
                    <input type="checkbox" name="flags" value="os" checked>
                    Ordens de serviço
                </label>

                <label class="flag">
                    <input type="checkbox" name="flags" value="kg" checked>
                    Abastecimentos e KG
                </label>

                <label class="flag">
                    <input type="checkbox" name="flags" value="horimetro" checked>
                    Horas trabalhadas
                </label>

                <label class="flag">
                    <input type="checkbox" name="flags" value="custos">
                    Valores financeiros
                </label>

                <label class="flag">
                    <input type="checkbox" name="flags" value="tecnicos">
                    Técnicos responsáveis
                </label>

                <label class="flag">
                    <input type="checkbox" name="flags" value="descricoes">
                    Descrição dos serviços
                </label>
            </div>
        </section>

        <section class="card">
            <h2>📄 Conferência e envio</h2>

            <p class="aviso">
                Ambiente de teste. Nenhuma mensagem será enviada nesta etapa.
            </p>

            <div class="acoes">
                <button type="button" onclick="visualizarConfiguracao()">
                    🔎 Conferir configuração
                </button>

                <button type="button" onclick="compartilharRelatorio()">
                    📤 Compartilhar relatório
                </button>
            </div>

            <div id="resumo" hidden></div>
        </section>
    </form>
</main>

<script>
document.getElementById('mes').value =
    new Date().toLocaleDateString('en-CA').slice(0, 7);

function alternarCanal() {
    const canal = document.getElementById('canal').value;
    const campo = document.getElementById('destinatario');
    const rotulo = document.getElementById('rotuloDestino');

    campo.value = '';

    if (canal === 'email') {
        campo.type = 'email';
        campo.placeholder = 'destinatario@empresa.com.br';
        rotulo.textContent = 'E-mail do destinatário';
    } else {
        campo.type = 'tel';
        campo.placeholder = '+55 11 99999-9999';
        rotulo.textContent = 'Número do WhatsApp';
    }
}

function visualizarConfiguracao() {
    const form = document.getElementById('formEnvio');
    if (!form.reportValidity()) return;

    const mes = document.getElementById('mes').value;
    const unidade = document.getElementById('unidade').value;
    const canal = document.getElementById('canal').value;
    const destinatario = document.getElementById('destinatario').value;
    const flags = [...document.querySelectorAll(
        'input[name="flags"]:checked'
    )].map(input => input.parentElement.textContent.trim());

    const resumo = document.getElementById('resumo');
    resumo.replaceChildren();

    const itens = [
        ['Período', mes],
        ['Unidade', unidade],
        ['Canal', canal],
        ['Destinatário', destinatario || 'Não informado'],
        ['Informações', flags.join(', ') || 'Nenhuma']
    ];

    for (const [titulo, valor] of itens) {
        const linha = document.createElement('div');
        const destaque = document.createElement('strong');
        destaque.textContent = titulo + ': ';
        linha.append(destaque, document.createTextNode(valor));
        resumo.appendChild(linha);
    }

    resumo.hidden = false;
}

function compartilharRelatorio() {
    const canal = document.getElementById('canal').value;
    const destinatario = document.getElementById('destinatario').value.trim();
    const mes = document.getElementById('mes').value;
    const unidade = document.getElementById('unidade').value;
    const mensagem = document.getElementById('mensagem').value.trim();

    if (!mes || !destinatario) {
        alert('Informe o mês e o destinatário.');
        return;
    }

    const texto = `${mensagem}\n\nPeríodo: ${mes}\nUnidade: ${unidade}`;

    if (canal === 'email') {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(destinatario)) {
            alert('Informe um e-mail válido.');
            return;
        }

        const assunto = `Relatório de Gás - ${mes}`;

        const url = 'mailto:' + encodeURIComponent(destinatario)
            + '?subject=' + encodeURIComponent(assunto)
            + '&body=' + encodeURIComponent(texto);

        window.location.href = url;
        return;
    }

    const telefone = destinatario.replace(/\D/g, '');

    if (!/^55\d{10,11}$/.test(telefone)) {
        alert('Informe o WhatsApp com código 55 e DDD.');
        return;
    }

    const url = 'https://wa.me/' + telefone
        + '?text=' + encodeURIComponent(texto);

    window.open(url, '_blank', 'noopener,noreferrer');
}
</script>

</body>
</html>
