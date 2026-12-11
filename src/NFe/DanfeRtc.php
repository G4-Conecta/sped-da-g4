<?php

namespace NFePHP\DA\NFe;

use Com\Tecnick\Barcode\Barcode;

/**
 * DANFE do leiaute da Reforma Tributária do Consumo (NT 2026.010), retrato e paisagem.
 *
 * Reaproveita canhoto, chave e transporte da Danfe, adaptando cabeçalho fiscal, destinatário,
 * fatura, totais, grade de itens (IBS, CBS e IS) e dados adicionais com QR Code.
 * Na grade de itens, as linhas fixas do modelo (ICMS, IBS/CBS, IS e IPI) saem sempre, zeradas
 * quando o grupo ou a tag não existem, como recomenda a SEFAZ. Fora delas, tag ausente fica em branco.
 */
class DanfeRtc extends Danfe
{
    /** Margem padrão nas 4 bordas, em mm, para não cortar em impressoras físicas. */
    const MARGEM_PADRAO = 6;
    /** Acima disso a fatura vira uma linha de aviso, como na Danfe (que avisa acima de 7). */
    const MAX_DUPLICATAS = 15;
    /** Largura do quadro do QR Code, ao lado dos dados adicionais, em mm. */
    const LARGURA_QR = 35;
    /** Altura mínima dos dados adicionais para o QR Code ter uns 25 mm. */
    const ALTURA_MIN_QR = 27;
    /** Separador dos pares de tributo na mesma linha. */
    const SEPARADOR_PAR = ' / ';
    /** Pontos mínimos entre o rótulo e o valor do tributo. */
    const PONTOS_MIN = 2;
    /** Consulta pública da NF-e no portal nacional (produção e homologação). */
    const URL_QR_PRODUCAO =
        'https://www.nfe.fazenda.gov.br/portal/consultaRecaptcha.aspx?tipoConsulta=completa&nfe=';
    const URL_QR_HOMOLOGACAO =
        'https://hom.nfe.fazenda.gov.br/portal/consultaRecaptcha.aspx?tipoConsulta=completa&nfe=';

    /**
     * Endereço customizado de consulta do QR Code; quando nulo, escolhe o portal nacional
     * conforme o ambiente da NF-e (tpAmb: 1 = produção, 2 = homologação).
     *
     * @var string|null
     */
    protected $urlConsultaQrCode = null;

    /**
     * @param string $xml
     */
    public function __construct($xml)
    {
        parent::__construct($xml);
        // Margem de 6 mm nas 4 bordas; printParameters() ainda pode alterar.
        $this->margsup = self::MARGEM_PADRAO;
        $this->marginf = self::MARGEM_PADRAO;
        $this->margesq = self::MARGEM_PADRAO;
        // Sem "Powered by NFePHP" no rodapé; creditsIntegratorFooter() ainda pode religar.
        $this->powered = false;
        $this->hCabecalho = 54;
        $this->hCabecalhoItens = 12;
        $this->hImposto = empty($this->dom) ? 18 : $this->alturaImpostoRtc();
    }

    /**
     * Troca o endereço de consulta do QR Code; a chave de acesso é acrescentada no fim.
     *
     * @param string $url
     * @return void
     */
    public function setUrlConsultaQrCode($url)
    {
        $this->urlConsultaQrCode = (string) $url;
    }

    /**
     * @return DanfeRtcPdf
     */
    protected function novoPdf()
    {
        return new DanfeRtcPdf($this->orientacao, 'mm', $this->papel);
    }

    /**
     * Inclui CRT e reserva o quadro de regime de apuração do IBS/CBS.
     *
     * @param float $x
     * @param float $y
     * @param string $pag
     * @param string $totPag
     * @return float
     */
    protected function header($x = 0, $y = 0, $pag = '1', $totPag = '1')
    {
        $y = parent::header($x, $y, $pag, $totPag);
        $maxW = $this->larguraUtil($pag);
        $h = 7;
        $wCrt = round($maxW * 0.5, 0);
        $crt = $this->getTagValue($this->emit, 'CRT');
        $this->caixa($x, $y, $wCrt, $h, 'CÓDIGO DE REGIME TRIBUTÁRIO', $this->rotuloCrt($crt), 10, 'C');
        $this->caixa(
            $x + $wCrt,
            $y,
            $maxW - $wCrt,
            $h,
            'TIPO DE REGIME DE APURAÇÃO DO IBS E DA CBS',
            '',
            10,
            'C'
        );

        return $y + $h;
    }

    /**
     * IE, IE do substituto e CNPJ/CPF em terços: a inscrição municipal fica só no quadro do ISSQN.
     *
     * @param float $x
     * @param float $y
     * @param float $maxW
     * @param float $h
     * @return void
     */
    protected function linhaInscricoes($x, $y, $maxW, $h)
    {
        $w = round($maxW / 3, 0);
        $this->caixa($x, $y, $w, $h, 'INSCRIÇÃO ESTADUAL', $this->getTagValue($this->emit, 'IE'), 10, 'C');
        $this->caixa(
            $x + $w,
            $y,
            $w,
            $h,
            'INSCRIÇÃO ESTADUAL DO SUBSTITUTO TRIBUTÁRIO',
            $this->getTagValue($this->emit, 'IEST'),
            10,
            'C'
        );
        $this->caixa($x + 2 * $w, $y, $maxW - 2 * $w, $h, 'CNPJ / CPF', $this->documentoEmitente(), 10, 'C');
    }

    /**
     * Mesma grade da Danfe, com FONE / FAX antes da UF na terceira linha.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function destinatarioDANFE($x = 0, $y = 0)
    {
        $maxW = $this->larguraUtil(1);
        $h = 7;
        $y = $this->tituloBloco($x, $y, $maxW, 'DESTINATÁRIO / REMETENTE');

        $wNome = round($maxW * 0.61, 0);
        $wDoc = round($maxW * 0.23, 0);
        $wData = $maxW - $wNome - $wDoc;
        $this->caixa($x, $y, $wNome, $h, 'NOME / RAZÃO SOCIAL', $this->getTagValue($this->dest, 'xNome'), 10, 'L');
        $this->caixa($x + $wNome, $y, $wDoc, $h, 'CNPJ / CPF', $this->documentoDestinatario(), 10, 'C');
        $emissao = $this->getTagValue($this->ide, 'dEmi') ?: substr($this->getTagValue($this->ide, 'dhEmi'), 0, 10);
        $this->caixa($x + $wNome + $wDoc, $y, $wData, $h, 'DATA DE EMISSÃO', $this->ymdTodmy($emissao), 10, 'C');

        $y += $h;
        $wEnd = round($maxW * 0.47, 0);
        $wBairro = round($maxW * 0.21, 0);
        $wCep = $maxW - $wEnd - $wBairro - $wData;
        $endereco = $this->getTagValue($this->dest, 'xLgr') . ', ' . $this->getTagValue($this->dest, 'nro')
            . $this->getTagValue($this->dest, 'xCpl', ' - ');
        $this->caixa($x, $y, $wEnd, $h, 'ENDEREÇO', $endereco, 10, 'L');
        $bairro = $this->getTagValue($this->dest, 'xBairro');
        $this->caixa($x + $wEnd, $y, $wBairro, $h, 'BAIRRO / DISTRITO', $bairro, 10, 'C');
        $cep = $this->getTagValue($this->dest, 'CEP');
        $this->caixa(
            $x + $wEnd + $wBairro,
            $y,
            $wCep,
            $h,
            'CEP',
            $cep === '' ? '' : $this->formatField($cep, '#####-###'),
            10,
            'C'
        );
        $saida = $this->getTagValue($this->ide, 'dSaiEnt') ?: substr($this->getTagValue($this->ide, 'dhSaiEnt'), 0, 10);
        $this->caixa(
            $x + $maxW - $wData,
            $y,
            $wData,
            $h,
            'DATA DE ENTRADA / SAÍDA',
            $saida === '' ? '' : $this->ymdTodmy($saida),
            10,
            'C'
        );

        $y += $h;
        $wUf = 8;
        $wFone = round(($maxW - $wEnd - $wData - $wUf) / 2, 0);
        $wIe = $maxW - $wEnd - $wData - $wUf - $wFone;
        $municipio = $this->getTagValue($this->dest, 'xMun');
        $pais = $this->getTagValue($this->dest, 'xPais');
        if (strtoupper(trim($municipio)) === 'EXTERIOR' && $pais !== '') {
            $municipio .= ' - ' . $pais;
        }
        $cursor = $x;
        $campos = [
            [$wEnd, 'MUNICÍPIO', $municipio, 'L'],
            [$wFone, 'FONE / FAX', $this->getTagValue($this->dest, 'fone'), 'C'],
            [$wUf, 'UF', $this->getTagValue($this->dest, 'UF'), 'C'],
            [$wIe, 'INSCRIÇÃO ESTADUAL', $this->getTagValue($this->dest, 'IE'), 'C'],
            [$wData, 'HORA DE SAÍDA', $this->horaSaida(), 'C'],
        ];
        foreach ($campos as $campo) {
            $this->caixa($cursor, $y, $campo[0], $h, $campo[1], $campo[2], 10, $campo[3]);
            $cursor += $campo[0];
        }

        return $y + $h;
    }

    /**
     * @return string
     */
    protected function documentoDestinatario()
    {
        $cnpj = $this->getTagValue($this->dest, 'CNPJ');
        if ($cnpj !== '') {
            return $this->formatField($cnpj, '##.###.###/####-##');
        }
        $cpf = $this->getTagValue($this->dest, 'CPF');

        return $cpf === '' ? '' : $this->formatField($cpf, '###.###.###-##');
    }

    /**
     * @return string
     */
    protected function horaSaida()
    {
        $hora = $this->getTagValue($this->ide, 'hSaiEnt');
        if ($hora !== '') {
            return $hora;
        }
        $dhSaiEnt = $this->getTagValue($this->ide, 'dhSaiEnt');
        // Sem a tag, toDateTime('') devolveria a hora atual.
        $dataHora = $dhSaiEnt === '' ? false : $this->toDateTime($dhSaiEnt);

        return $dataHora ? $dataHora->format('H:i:s') : '';
    }

    /**
     * Duplicatas em grade: FATURA/DUPLICATA, VENCIMENTO e VALOR, três por linha (quatro na paisagem).
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function fatura($x, $y)
    {
        $w = $this->larguraUtil(1);
        $y = $this->tituloBloco($x, $y, $w, 'FATURA / DUPLICATAS');
        $textoFatura = $this->getTextoFatura();
        if ($textoFatura !== '' && $this->exibirTextoFatura) {
            $aFont = ['font' => $this->fontePadrao, 'size' => 8, 'style' => ''];
            $this->pdf->textBox($x, $y, $w, 6, $textoFatura, $aFont, 'C', 'L', 1, '');
            $y += 7;
        }
        if ($this->dup->length > self::MAX_DUPLICATAS) {
            $aFont = ['font' => $this->fontePadrao, 'size' => 9, 'style' => ''];
            $texto = 'Existem mais de ' . self::MAX_DUPLICATAS . ' duplicatas registradas, portanto não '
                . 'serão exibidas, confira diretamente pelo XML.';
            $this->pdf->textBox($x, $y, $w, 6, $texto, $aFont, 'C', 'C', 1, '');

            return $y + 6;
        }

        $porLinha = $this->orientacao === 'P' ? 3 : 4;
        $wGrupo = $w / $porLinha;
        $larguras = [$wGrupo * 0.4, $wGrupo * 0.3, $wGrupo * 0.3];
        $h = 7;
        $duplicatas = [];
        foreach ($this->dup as $dup) {
            $vencimento = $this->getTagValue($dup, 'dVenc');
            $duplicatas[] = [
                ['FATURA/DUPLICATA', $this->getTagValue($dup, 'nDup')],
                ['VENCIMENTO', $vencimento === '' ? '' : $this->ymdTodmy($vencimento)],
                ['VALOR', $this->textoNumero($dup, 'vDup')],
            ];
        }
        foreach (array_chunk($duplicatas, $porLinha) as $linha) {
            $cursor = $x;
            foreach ($linha as $campos) {
                foreach ($campos as $i => $campo) {
                    $this->caixa($cursor, $y, $larguras[$i], $h, $campo[0], $campo[1], 10, $i === 0 ? 'L' : 'R');
                    $cursor += $larguras[$i];
                }
            }
            $y += $h;
        }

        return $y;
    }

    /**
     * Totais em três blocos: produtos/nota, ICMS/IPI e IBS/CBS/IS.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function imposto($x, $y)
    {
        $w = $this->larguraUtil(1);
        $y = $this->tituloBloco($x, $y, $w, 'TOTAL DOS PRODUTOS E TOTAL DA NOTA');
        $y = $this->linhaTotais($x, $y, $w, [
            ['VALOR TOTAL DOS PRODUTOS', $this->textoNumero($this->ICMSTot, 'vProd')],
            ['VALOR DO FRETE', $this->textoNumero($this->ICMSTot, 'vFrete')],
            ['VALOR DO SEGURO', $this->textoNumero($this->ICMSTot, 'vSeg')],
            ['DESCONTO', $this->textoNumero($this->ICMSTot, 'vDesc')],
            ['OUTRAS DESPESAS', $this->textoNumero($this->ICMSTot, 'vOutro')],
        ]);
        $y = $this->linhaTotais($x, $y, $w, [
            ['VALOR TOTAL DA NOTA', $this->textoNumero($this->ICMSTot, 'vNF')],
        ]);

        $y = $this->tituloBloco($x, $y, $w, 'TOTAL DO ICMS / IPI');
        $y = $this->linhaTotais($x, $y, $w, [
            ['BASE DE CÁLCULO DO ICMS', $this->textoNumero($this->ICMSTot, 'vBC')],
            ['VALOR DO ICMS', $this->textoNumero($this->ICMSTot, 'vICMS')],
            ['BASE DE CÁLCULO DO ICMS ST', $this->textoNumero($this->ICMSTot, 'vBCST')],
            ['VALOR DO ICMS ST', $this->textoNumero($this->ICMSTot, 'vST')],
            ['VALOR DO IPI', $this->textoNumero($this->ICMSTot, 'vIPI')],
        ]);
        $opcionais = $this->camposIcmsOpcionais();
        foreach (array_chunk($opcionais, 4) as $linha) {
            $y = $this->linhaTotais($x, $y, $w, $linha);
        }

        $ibs = $this->dom->getElementsByTagName('IBSCBSTot')->item(0);
        $isTot = $this->dom->getElementsByTagName('ISTot')->item(0);
        $y = $this->tituloBloco($x, $y, $w, 'TOTAL DO IBS / CBS / IS');
        $y = $this->linhaTotais($x, $y, $w, [
            ['VALOR DA CBS', $this->textoNumero($ibs, 'vCBS')],
            ['VALOR DO IBS UF', $this->textoNumero($ibs, 'vIBSUF')],
            ['VALOR DO IBS MUNICÍPIO', $this->textoNumero($ibs, 'vIBSMun')],
            ['VALOR DO IMPOSTO SELETIVO', $this->textoNumero($isTot, 'vIS')],
        ]);
        $mono = $this->camposMonoOpcionais();
        if (!empty($mono)) {
            $y = $this->linhaTotais($x, $y, $w, $mono);
        }

        return $y;
    }

    /**
     * O ISSQN vem logo após os totais, antes do transportador, como nos modelos da NT 2026.010
     * (retrato e paisagem), na largura útil da folha.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function transporte($x, $y)
    {
        if ($this->temIssqn()) {
            $w = $this->larguraUtil(1);
            $y = $this->tituloBloco($x, $y, $w, 'CÁLCULO DO ISSQN');
            $y = $this->linhaTotais($x, $y, $w, [
                ['INSCRIÇÃO MUNICIPAL', $this->getTagValue($this->emit, 'IM')],
                ['VALOR TOTAL DOS SERVIÇOS', $this->textoNumero($this->ISSQNtot, 'vServ')],
                ['BASE DE CÁLCULO DO ISSQN', $this->textoNumero($this->ISSQNtot, 'vBC')],
                ['VALOR DO ISSQN', $this->textoNumero($this->ISSQNtot, 'vISS')],
            ]) + 1;
        }

        return parent::transporte($x, $y);
    }

    /**
     * Já impresso antes do transportador (transporte).
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function issqn($x, $y)
    {
        return $y;
    }

    /**
     * @return bool
     */
    protected function temIssqn()
    {
        return isset($this->ISSQNtot) && $this->getTagValue($this->ISSQNtot, 'vServ') > 0;
    }

    /**
     * Grade em faixa: identificação do item e, abaixo, base, alíquota e valor.
     *
     * @param float $x
     * @param float $y
     * @param int $nInicio
     * @param float $hmax
     * @param int $pag
     * @param int $totpag
     * @param float $hCabecItens
     * @return float
     */
    protected function itens($x, $y, &$nInicio, $hmax, $pag = 0, $totpag = 0, $hCabecItens = 7)
    {
        $this->medirFolha1($y, $hmax, $pag);
        $proximo = $this->det->item($nInicio);
        if ($proximo !== null && $hmax < $hCabecItens + $this->calculeHeight($proximo)) {
            // Nem um item cabe (paisagem com todos os quadros): a grade começa na folha seguinte,
            // em vez de uma grade sem altura sob os quadros de baixo.
            return $y;
        }
        $oldX = $x;
        $oldY = $y;
        $w = $this->larguraUtil($pag);
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, 4, 'DADOS DOS PRODUTOS / SERVIÇOS', $aFont, 'T', 'L', 0, '');
        $y += 3;
        $hmax += 1;
        $this->pdf->textBox($x, $y, $w, $hmax);
        $this->cabecalhoItens($x, $y, $w);
        $y += 8;

        $totItens = $this->det->length;
        $i = 0;
        $hUsado = $hCabecItens;
        foreach ($this->det as $det) {
            if ($i >= $nInicio) {
                $h = $this->calculeHeight($det, false);
                $hUsado += $h;
                if (($hmax - $hUsado) < 1 && $i < $totItens) {
                    if ($pag == $totpag) {
                        $totpag++;
                    }
                    $nInicio = $i;
                    break;
                }
                $this->faixaItem($oldX, $y, $w, $h, $det);
                $y += $h;
                $this->qtdeItensProc++;
            }
            $i++;
        }

        return $oldY + $hmax;
    }

    /**
     * @param \DOMElement $item
     * @param bool $mostrarUnidadeTributavel
     * @return float
     */
    protected function calculeHeight($item, $mostrarUnidadeTributavel = false)
    {
        return $this->medidaFaixa($item)['h'];
    }

    /**
     * @return int
     */
    protected function alturaImpostoRtc()
    {
        $linhasOpcionais = (int) ceil(count($this->camposIcmsOpcionais()) / 4);
        // Três títulos e quatro linhas fixas: produtos (duas), ICMS/IPI e IBS/CBS/IS.
        $h = 3 * 3 + 7 * 4;
        $h += $linhasOpcionais * 7;
        if (!empty($this->camposMonoOpcionais())) {
            $h += 7;
        }

        return $h + 1;
    }

    /**
     * Campos condicionados do bloco ICMS/IPI (NT 2026.010, item 4.4): só com valor no XML.
     * A lib grava esses totais zerados mesmo sem a operação, então zero não conta.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function camposIcmsOpcionais()
    {
        $campos = [];
        $mapa = [
            'vFCP' => ['VALOR DO FCP', false],
            'vFCPST' => ['VALOR DO FCP RETIDO POR ST', false],
            'vICMSUFDest' => ['VALOR DO DIFAL NA UF DE DESTINO', false],
            'vFCPUFDest' => ['VALOR DO FCP NA UF DE DESTINO', false],
            'qBCMono' => ['BC DO ICMS MONOFÁSICO', true],
            'vICMSMono' => ['VALOR DO ICMS MONOFÁSICO', false],
            'qBCMonoReten' => ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', true],
            'vICMSMonoReten' => ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO', false],
        ];
        foreach ($mapa as $tag => $def) {
            if ($this->valorPositivo($this->ICMSTot, $tag)) {
                $campos[] = [$def[0], $def[1]
                    ? $this->textoQuantidade($this->ICMSTot, $tag)
                    : $this->textoNumero($this->ICMSTot, $tag)];
            }
        }

        return $campos;
    }

    /**
     * Monofasia do bloco IBS/CBS/IS (NT 2026.010, itens 4.1 e 4.4): o par normal com o
     * grupo gMono, o par por retenção quando houver retenção. A lib grava gMono zerado
     * em toda nota, então o grupo só conta com algum valor.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function camposMonoOpcionais()
    {
        if (empty($this->dom)) {
            return [];
        }
        $tot = $this->dom->getElementsByTagName('IBSCBSTot')->item(0);
        $gMono = $this->primeiroFilho($tot, 'gMono');
        $campos = [];
        $pares = [
            [['vIBSMono', 'VALOR DO IBS MONOFÁSICO'], ['vCBSMono', 'VALOR DA CBS MONOFÁSICA']],
            [
                ['vIBSMonoReten', 'VALOR DO IBS MONOFÁSICO POR RETENÇÃO'],
                ['vCBSMonoReten', 'VALOR DA CBS MONOFÁSICA POR RETENÇÃO'],
            ],
        ];
        foreach ($pares as $par) {
            if (!$this->valorPositivo($gMono, $par[0][0]) && !$this->valorPositivo($gMono, $par[1][0])) {
                continue;
            }
            foreach ($par as $campo) {
                $campos[] = [$campo[1], $this->textoNumero($gMono, $campo[0])];
            }
        }

        return $campos;
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return bool
     */
    protected function valorPositivo($node, $tag)
    {
        $campo = $this->primeiroFilho($node, $tag);

        return !empty($campo) && (float) $campo->nodeValue > 0;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param string $texto
     * @return float
     */
    protected function tituloBloco($x, $y, $w, $texto)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, 4, $texto, $aFont, 'T', 'L', 0, '');

        return $y + 3;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param array<int, array{0: string, 1: string}> $campos
     * @return float
     */
    protected function linhaTotais($x, $y, $w, array $campos)
    {
        $n = max(1, count($campos));
        $largura = $w / $n;
        $h = 7;
        $cursor = $x;
        foreach ($campos as $campo) {
            $this->caixa($cursor, $y, $largura, $h, $campo[0], $campo[1], 10);
            $cursor += $largura;
        }

        return $y + $h;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $titulo
     * @param string $valor
     * @param int $tamanhoValor
     * @param string $alinhamento L, C ou R, como no textBox
     * @return void
     */
    protected function caixa($x, $y, $w, $h, $titulo, $valor, $tamanhoValor, $alinhamento = 'R')
    {
        // Mesmo desenho dos quadros herdados da Danfe.
        $fontTitulo = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $fontValor = ['font' => $this->fontePadrao, 'size' => $tamanhoValor, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, $h, $titulo, $fontTitulo, 'T', 'L', 1, '');
        $this->pdf->textBox($x, $y, $w, $h, $valor, $fontValor, 'B', $alinhamento, 0, '');
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @return void
     */
    protected function cabecalhoItens($x, $y, $w)
    {
        $cols = $this->colunasItem($w);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => 'B'];
        $h = 8;
        $labels = [
            "DESCRIÇÃO DO PRODUTO / SERVIÇO",
            "CST / CFOP",
            "QTD / UN",
            "VLR UNIT",
            "VLR TOTAL",
            "BASES DE CÁLCULO",
            "ALÍQUOTAS",
            "VALOR DOS TRIBUTOS",
        ];
        foreach ($cols as $i => $largura) {
            $this->pdf->textBox($x, $y, $largura, $h, $labels[$i], $aFont, 'C', 'C', 1, '', false);
            $x += $largura;
        }
    }

    /**
     * Uma faixa por item: identificação à esquerda e quatro linhas de tributo à direita.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param \DOMElement $det
     * @return void
     */
    protected function faixaItem($x, $y, $w, $h, $det)
    {
        $medida = $this->medidaFaixa($det);
        $cols = $this->colunasItem($w);
        $lh = $medida['lh'];
        $hMiolo = $medida['hMiolo'];
        $prod = $det->getElementsByTagName('prod')->item(0);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];

        $cursor = $x;
        foreach ($cols as $i => $largura) {
            if ($i > 0) {
                $this->pdf->line($cursor, $y, $cursor, $y + $hMiolo);
            }
            $cursor += $largura;
        }

        $this->pdf->textBox($x, $y, $cols[0], $medida['hNome'], $medida['nome'], $aFont, 'T', 'L', 0, '', false);
        if ($medida['info'] !== '') {
            // false: quebra em linhas mantendo a fonte; o padrão (true) encolhe a fonte até caber numa linha.
            $this->pdf->textBox(
                $x,
                $y + $medida['hNome'],
                $cols[0],
                $medida['hInfo'],
                $medida['info'],
                $aFont,
                'T',
                'L',
                0,
                '',
                false
            );
        }
        $this->pdf->textBox($x, $y + $hMiolo - $lh, $cols[0], $lh, $medida['rodape'], $aFont, 'B', 'L', 0, '');

        $xCst = $x + $cols[0];
        $cst = $this->cstItem($det);
        $cfop = $this->getTagValue($prod, 'CFOP');
        $cst = $cst === '' ? '' : 'CST ' . $cst;
        $cfop = $cfop === '' ? '' : 'CFOP ' . $cfop;
        $this->pdf->textBox($xCst, $y, $cols[1], $lh, $cst, $aFont, 'T', 'C', 0, '');
        $this->pdf->textBox($xCst, $y + $lh, $cols[1], $lh, $cfop, $aFont, 'T', 'C', 0, '');

        $xQtd = $xCst + $cols[1];
        $un = $this->getTagValue($prod, 'uCom');
        $this->pdf->textBox($xQtd, $y, $cols[2], $lh, $this->textoQuantidade($prod, 'qCom'), $aFont, 'T', 'C', 0, '');
        $this->pdf->textBox($xQtd, $y + $lh, $cols[2], $lh, $un === '' ? '' : '[' . $un . ']', $aFont, 'T', 'C', 0, '');

        $xUnit = $xQtd + $cols[2];
        $this->pdf->textBox($xUnit, $y, $cols[3], $lh, $this->textoNumero($prod, 'vUnCom'), $aFont, 'T', 'R', 0, '');
        $xTotal = $xUnit + $cols[3];
        $this->pdf->textBox($xTotal, $y, $cols[4], $lh, $this->textoNumero($prod, 'vProd'), $aFont, 'T', 'R', 0, '');

        $xBase = $xTotal + $cols[4];
        $xAliq = $xBase + $cols[5];
        $xValor = $xAliq + $cols[6];
        $colunas = [[$xBase, $cols[5]], [$xAliq, $cols[6]], [$xValor, $cols[7]]];
        foreach (array_values($medida['tributos']) as $c => $linhas) {
            foreach ($linhas as $i => $segmentos) {
                $this->linhaPontilhada($colunas[$c][0], $y + ($i * $lh), $colunas[$c][1], $lh, $segmentos, $aFont);
            }
        }

        $this->pdf->dashedHLine($x, $y + $hMiolo + 0.4, $w, 0.1, 120);
    }

    /**
     * Altura da faixa desenhada por faixaItem().
     *
     * @param \DOMElement $det
     * @return array<string, mixed> h, hMiolo, lh, hNome, hInfo, nome, info, rodape e tributos
     */
    protected function medidaFaixa($det)
    {
        $cols = $this->colunasItem($this->larguraUtil(1));
        $wDesc = max(10, $cols[0] - 1);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $lh = 3.3;
        $prod = $det->getElementsByTagName('prod')->item(0);
        $nome = $prod ? $this->getTagValue($prod, 'xProd') : '';
        $codigo = $prod ? $this->getTagValue($prod, 'cProd') : '';
        // O modelo da NT não tem a coluna do código, que o MOC (Anexo II, 3.1.7) não deixa suprimir:
        // vai no início da descrição, que quebra em linhas sem encolher a fonte.
        $nome = $codigo === '' ? $nome : $codigo . ' - ' . $nome;
        $info = $this->getTagValue($det, 'infAdProd');
        // O textBox sem $force avança uma linha por tamanho da fonte (fontSize, em mm): as alturas
        // saem da fonte usada, não de um valor fixo. A 1ª linha do nome ocupa a linha da grade ($lh).
        $nNome = max(1, (int) $this->pdf->getNumLines($nome, $wDesc, $aFont));
        $hNome = $lh + ($nNome - 1) * $this->pdf->fontSize;
        $nInfo = $info === '' ? 0 : max(1, (int) $this->pdf->getNumLines($info, $wDesc, $aFont));
        $hInfo = $nInfo * $this->pdf->fontSize;
        $tributos = $this->tributosItem($det);
        $hTexto = $hNome + $hInfo;
        $hNcm = $lh;
        // Considera as linhas fixas e eventuais linhas extras (como monofasia).
        $hTax = max(2, count($tributos['bases']), count($tributos['aliquotas']), count($tributos['valores'])) * $lh;
        $hMiolo = max($hTexto + $hNcm, $hTax);

        return [
            'h' => round($hMiolo + 1.2, 2),
            'hMiolo' => $hMiolo,
            'lh' => $lh,
            'hNome' => $hNome,
            'hInfo' => $hInfo,
            'nome' => $nome,
            'info' => $info,
            'rodape' => $this->rodapeItem($det),
            'tributos' => $tributos,
        ];
    }

    /**
     * @param float $w
     * @return float[]
     */
    protected function colunasItem($w)
    {
        // Descrição mais estreita, como no modelo: alíquotas e valores precisam de espaço para os
        // pares com pontos (ICMS....0,00% / CBS....0,90%) sem encolher a fonte.
        $partes = [0.21, 0.07, 0.08, 0.085, 0.085, 0.12, 0.18];
        $cols = [];
        $usado = 0;
        foreach ($partes as $parte) {
            $largura = round($w * $parte, 0);
            $cols[] = $largura;
            $usado += $largura;
        }
        $cols[] = $w - $usado;

        return $cols;
    }

    /**
     * Base, alíquota e valor do item no modelo da NT 2026.010 (item 4.3): cada linha
     * leva o rótulo do tributo; as linhas fixas saem zeradas quando a tag não existe no XML.
     * Bases uma por linha; alíquotas e valores em pares na ordem do modelo (ICMS, CBS, IBS UF,
     * IPI, IBS MUN, IS). Monofasia (CST 620) vem de gIBSCBSMono em linhas extras.
     *
     * @param \DOMElement $det
     * @return array{
     *     bases: array<int, array<int, array{0: string, 1: string}>>,
     *     aliquotas: array<int, array<int, array{0: string, 1: string}>>,
     *     valores: array<int, array<int, array{0: string, 1: string}>>
     * }
     */
    protected function tributosItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $icms = $imposto ? $imposto->getElementsByTagName('ICMS')->item(0) : null;
        $ipi = $imposto ? $imposto->getElementsByTagName('IPI')->item(0) : null;
        $is = $this->primeiroFilho($imposto, 'IS');
        $ibscbs = $this->primeiroFilho($imposto, 'IBSCBS');
        $gIbsCbs = $this->primeiroFilho($ibscbs, 'gIBSCBS');
        $gIbsUf = $this->primeiroFilho($gIbsCbs, 'gIBSUF');
        $gIbsMun = $this->primeiroFilho($gIbsCbs, 'gIBSMun');
        $gCbs = $this->primeiroFilho($gIbsCbs, 'gCBS');

        $zero = '0,00';
        $bases = [
            ['ICMS', $this->textoNumero($icms, 'vBC') ?: $zero],
            ['IBS/CBS', $this->textoNumero($gIbsCbs, 'vBC') ?: $zero],
            ['IS', $this->textoNumero($is, 'vBCIS') ?: $zero],
            ['IPI', $this->textoNumero($ipi, 'vBC') ?: $zero],
        ];
        $aliquotas = [
            ['ICMS', $this->textoPercentual($icms, 'pICMS') ?: $zero . '%'],
            ['CBS', $this->textoPercentual($gCbs, 'pCBS') ?: $zero . '%'],
            ['IBS UF', $this->textoPercentual($gIbsUf, 'pIBSUF') ?: $zero . '%'],
            ['IPI', $this->textoPercentual($ipi, 'pIPI') ?: $zero . '%'],
            ['IBS MUN', $this->textoPercentual($gIbsMun, 'pIBSMun') ?: $zero . '%'],
            ['IS', $this->textoPercentual($is, 'pIS') ?: $zero . '%'],
        ];
        $valores = [
            ['ICMS', $this->textoNumero($icms, 'vICMS') ?: $zero],
            ['CBS', $this->textoNumero($gCbs, 'vCBS') ?: $zero],
            ['IBS UF', $this->textoNumero($gIbsUf, 'vIBSUF') ?: $zero],
            ['IPI', $this->textoNumero($ipi, 'vIPI') ?: $zero],
            ['IBS MUN', $this->textoNumero($gIbsMun, 'vIBSMun') ?: $zero],
            ['IS', $this->textoNumero($is, 'vIS') ?: $zero],
        ];
        $cols = $this->colunasItem($this->larguraUtil(1));
        // Linhas fixas do modelo: bases uma por linha; alíquotas e valores nos pares
        // ICMS/CBS, IBS UF/IPI e IBS MUN/IS, sempre na mesma posição.
        $linhas = [
            'bases' => $this->linhasRotuladas($bases),
            'aliquotas' => $this->linhasEmPares($aliquotas, $cols[6]),
            'valores' => $this->linhasEmPares($valores, $cols[7]),
        ];
        $prod = $det->getElementsByTagName('prod')->item(0);
        $unidade = $prod ? $this->getTagValue($prod, 'uTrib') : '';
        $grupos = $this->tributosMonoItem($this->primeiroFilho($ibscbs, 'gIBSCBSMono'), $unidade);
        // Monofasia em linhas extras, só com o que existe; cada grupo fecha os próprios pares.
        foreach ($grupos as $grupo) {
            $linhas['bases'] = array_merge($linhas['bases'], $this->linhasRotuladas($grupo[0]));
            $linhas['aliquotas'] = array_merge(
                $linhas['aliquotas'],
                $this->linhasRotuladas($grupo[1], $cols[6])
            );
            $linhas['valores'] = array_merge(
                $linhas['valores'],
                $this->linhasRotuladas($grupo[2], $cols[7])
            );
        }

        return $linhas;
    }

    /**
     * Monofasia do item em três grupos de [bases, alíquotas, valores]: padrão, retenção
     * (gMonoReten) e retido anteriormente (gMonoRet). Ad valorem traz base em R$ e
     * alíquota %; ad rem, quantidade e R$ por unidade. O padrão segue a ordem do modelo.
     *
     * @param \DOMElement|null $mono gIBSCBSMono
     * @param string $unidade uTrib do item: unidade da base e da alíquota ad rem
     * @return array<int, array<int, array<int, array{0: string, 1: string}>>>
     */
    protected function tributosMonoItem($mono, $unidade = '')
    {
        $vazio = [[[], [], []], [[], [], []], [[], [], []]];
        if (empty($mono)) {
            return $vazio;
        }
        $ibs = $this->primeiroFilho($mono, 'gIBSMonoAdValorem') ?: $this->primeiroFilho($mono, 'gIBSMonoAdRem');
        $cbs = $this->primeiroFilho($mono, 'gCBSMonoAdValorem') ?: $this->primeiroFilho($mono, 'gCBSMonoAdRem');

        $ibsPad = $this->primeiroFilho($ibs, 'gMonoPadrao');
        $cbsPad = $this->primeiroFilho($cbs, 'gMonoPadrao');
        $ufMun = $this->primeiroFilho($ibsPad, 'vIBSMonoUF') !== null;
        $padrao = [
            [['MONO', $this->baseMono($ibsPad ?: $cbsPad, 'vBCMono', 'qBCMono', $unidade)]],
            [
                ['CBS', $this->textoPercentual($cbsPad, 'pAliqMonoCBS')],
                ['CBS', $this->textoAdRem($cbsPad, 'adRemCBS', $unidade)],
                ['IBS UF', $this->textoPercentual($ibsPad, 'pAliqMonoUF')],
                ['IBS', $this->textoAdRem($ibsPad, 'adRemIBS', $unidade)],
                ['IBS MUN', $this->textoPercentual($ibsPad, 'pAliqMonoMun')],
            ],
            [
                ['CBS', $this->textoNumero($cbsPad, 'vCBSMono')],
                ['IBS UF', $this->textoNumero($ibsPad, 'vIBSMonoUF')],
                ['IBS', $ufMun ? '' : $this->textoNumero($ibsPad, 'vIBSMono')],
                ['IBS MUN', $this->textoNumero($ibsPad, 'vIBSMonoMun')],
            ],
        ];

        $ibsReten = $this->primeiroFilho($ibs, 'gMonoReten');
        $cbsReten = $this->primeiroFilho($cbs, 'gMonoReten');
        $reten = [
            [['RETEN', $this->baseMono($ibsReten ?: $cbsReten, 'vBCMonoReten', 'qBCMonoReten', $unidade)]],
            [
                ['CBS RETEN', $this->textoPercentual($cbsReten, 'pAliqMonoReten')],
                ['CBS RETEN', $this->textoAdRem($cbsReten, 'adRemCBSReten', $unidade)],
                ['IBS RETEN', $this->textoPercentual($ibsReten, 'pAliqMonoReten')],
                ['IBS RETEN', $this->textoAdRem($ibsReten, 'adRemIBSReten', $unidade)],
            ],
            [
                ['CBS RETEN', $this->textoNumero($cbsReten, 'vCBSMonoReten')],
                ['IBS RETEN', $this->textoNumero($ibsReten, 'vIBSMonoReten')],
            ],
        ];

        $retAnt = [[], [], [
            ['CBS RET ANT', $this->textoNumero($this->primeiroFilho($cbs, 'gMonoRet'), 'vCBSMonoRet')],
            ['IBS RET ANT', $this->textoNumero($this->primeiroFilho($ibs, 'gMonoRet'), 'vIBSMonoRet')],
        ]];

        return [$padrao, $reten, $retAnt];
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tagValor base em R$ (ad valorem)
     * @param string $tagQtd base em quantidade (ad rem)
     * @param string $unidade
     * @return string
     */
    protected function baseMono($grupo, $tagValor, $tagQtd, $unidade = '')
    {
        if ($this->primeiroFilho($grupo, $tagValor)) {
            return $this->textoNumero($grupo, $tagValor);
        }
        if (!$this->primeiroFilho($grupo, $tagQtd)) {
            return '';
        }

        return trim($this->textoQuantidade($grupo, $tagQtd) . ' ' . $unidade);
    }

    /**
     * Alíquota ad rem é em R$ por unidade tributável (ex.: R$ 1,0530/L), não percentual.
     *
     * @param \DOMElement|null $grupo
     * @param string $tag
     * @param string $unidade
     * @return string
     */
    protected function textoAdRem($grupo, $tag, $unidade = '')
    {
        $campo = $this->primeiroFilho($grupo, $tag);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }

        $unidade = $unidade !== '' ? $unidade : 'un';

        return 'R$ ' . number_format((float) $campo->nodeValue, 4, ',', '.') . '/' . $unidade;
    }

    /**
     * Pares fixos (0-1, 2-3, 4-5): o par que não cabe na coluna vai em duas linhas, sem
     * deslocar os pares seguintes.
     *
     * @param array<int, array{0: string, 1: string}> $itens
     * @param float $largura largura útil da coluna em mm
     * @return array<int, array<int, array{0: string, 1: string}>>
     */
    protected function linhasEmPares(array $itens, $largura)
    {
        $linhas = [];
        foreach (array_chunk($itens, 2) as $par) {
            $linhas = array_merge($linhas, $this->linhasRotuladas($par, $largura));
        }

        return $linhas;
    }

    /**
     * Linhas de tributo, descartando o que não existe no XML. Cada linha é uma lista de
     * segmentos [rótulo, valor]: um só, ou um par quando os dois cabem lado a lado na coluna.
     *
     * @param array<int, array{0: string, 1: string}> $itens
     * @param float $largura largura da coluna em mm; 0 = um por linha
     * @return array<int, array<int, array{0: string, 1: string}>>
     */
    protected function linhasRotuladas(array $itens, $largura = 0)
    {
        $segmentos = array_values(array_filter($itens, function ($item) {
            return $item[1] !== '';
        }));
        $linhas = [];
        for ($i = 0; $i < count($segmentos); $i++) {
            $par = isset($segmentos[$i + 1]) ? [$segmentos[$i], $segmentos[$i + 1]] : [];
            if ($largura > 0 && !empty($par) && $this->parCabe($par, $largura)) {
                $linhas[] = $par;
                $i++;
                continue;
            }
            $linhas[] = [$segmentos[$i]];
        }

        return $linhas;
    }

    /**
     * Cada metade da coluna leva rótulo, pontos e valor na fonte do item, sem encolher a fonte.
     *
     * @param array<int, array{0: string, 1: string}> $par
     * @param float $largura
     * @return bool
     */
    protected function parCabe(array $par, $largura)
    {
        $metade = $this->larguraSegmento($largura, 2);
        foreach ($par as $segmento) {
            if ($this->larguraMinimaSegmento($segmento) > $metade) {
                return false;
            }
        }

        return true;
    }

    /**
     * Largura útil de cada segmento na coluna, já sem o respiro das bordas e o separador.
     *
     * @param float $largura
     * @param int $quantidade
     * @return float
     */
    protected function larguraSegmento($largura, $quantidade)
    {
        $this->pdf->setFont($this->fontePadrao, '', 6);
        $util = $largura - 2 * DanfeRtcPdf::RESPIRO_X;
        if ($quantidade < 2) {
            return $util;
        }

        return ($util - $this->pdf->getStringWidth(self::SEPARADOR_PAR)) / 2;
    }

    /**
     * @param array{0: string, 1: string} $segmento
     * @return float
     */
    protected function larguraMinimaSegmento(array $segmento)
    {
        $this->pdf->setFont($this->fontePadrao, '', 6);

        return $this->pdf->getStringWidth($segmento[0] . ' ' . $segmento[1])
            + self::PONTOS_MIN * $this->pdf->getStringWidth('.');
    }

    /**
     * Uma linha de tributo como no modelo: "ICMS....... 0,00", ou duas metades separadas por " / ",
     * com o separador na mesma posição em todas as linhas.
     *
     * @param float $x
     * @param float $y
     * @param float $w largura da coluna
     * @param float $h
     * @param array<int, array{0: string, 1: string}> $segmentos
     * @param array<string, mixed> $aFont
     * @return void
     */
    protected function linhaPontilhada($x, $y, $w, $h, array $segmentos, array $aFont)
    {
        $wSeg = $this->larguraSegmento($w, count($segmentos));
        $wSep = $this->pdf->getStringWidth(self::SEPARADOR_PAR);
        // O textBox afasta o texto RESPIRO_X das bordas: a caixa de cada segmento é aberta
        // pelo mesmo tanto, para o segmento usar exatamente $wSeg.
        $r = DanfeRtcPdf::RESPIRO_X;
        $cursor = $x + $r;
        foreach ($segmentos as $i => $segmento) {
            if ($i > 0) {
                $this->pdf->textBox($cursor - $r, $y, $wSep + 2 * $r, $h, '/', $aFont, 'T', 'C', 0, '');
                $cursor += $wSep;
            }
            $this->pdf->setFont($this->fontePadrao, '', 6);
            $livre = $wSeg - $this->pdf->getStringWidth($segmento[0] . ' ' . $segmento[1]);
            if ($livre < 0) {
                // Segmento maior que a coluna: imprime junto para o textBox reduzir a fonte sem sobrepor.
                $this->pdf->textBox(
                    $cursor - $r,
                    $y,
                    $wSeg + 2 * $r,
                    $h,
                    $segmento[0] . ' ' . $segmento[1],
                    $aFont,
                    'T',
                    'L',
                    0,
                    ''
                );
                $cursor += $wSeg;
                continue;
            }
            $pontos = (int) floor($livre / $this->pdf->getStringWidth('.'));
            $this->pdf->textBox(
                $cursor - $r,
                $y,
                $wSeg + 2 * $r,
                $h,
                $segmento[0] . str_repeat('.', $pontos),
                $aFont,
                'T',
                'L',
                0,
                ''
            );
            $this->pdf->textBox($cursor - $r, $y, $wSeg + 2 * $r, $h, ' ' . $segmento[1], $aFont, 'T', 'R', 0, '');
            $cursor += $wSeg;
        }
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function rodapeItem($det)
    {
        $prod = $det->getElementsByTagName('prod')->item(0);
        $ncm = $prod ? $this->getTagValue($prod, 'NCM') : '';
        $classe = $this->cClassTribItem($det);
        $partes = [];
        if ($ncm !== '') {
            $partes[] = '[NCM ' . $ncm . ']';
        }
        if ($classe !== '') {
            $partes[] = '[cClassTrib ' . $classe . ']';
        }

        return implode(' ', $partes);
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tagCheia
     * @return string
     */
    protected function textoPercentual($grupo, $tagCheia)
    {
        $numero = $this->textoAliquota($grupo, $tagCheia);

        return $numero === '' ? '' : $numero . '%';
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function cstItem($det)
    {
        $ibscbs = $this->primeiroFilho($det->getElementsByTagName('imposto')->item(0), 'IBSCBS');
        $cst = $this->getTagValue($ibscbs, 'CST');
        if ($cst !== '') {
            return $cst;
        }
        $icms = $det->getElementsByTagName('ICMS')->item(0);
        $cst = $this->getTagValue($icms, 'CST');
        if ($cst === '') {
            $cst = $this->getTagValue($icms, 'CSOSN');
        }

        return $cst;
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function cClassTribItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $ibscbs = $this->primeiroFilho($imposto, 'IBSCBS');

        return $this->getTagValue($ibscbs, 'cClassTrib');
    }

    /**
     * Com gRed, a alíquota impressa é a efetiva. Sem a tag, usa a alíquota cheia.
     *
     * @param \DOMElement|null $grupo
     * @param string $tagCheia
     * @return string
     */
    protected function textoAliquota($grupo, $tagCheia)
    {
        if (empty($grupo)) {
            return '';
        }
        $gRed = $this->primeiroFilho($grupo, 'gRed');
        $origem = empty($gRed) ? $grupo : $gRed;
        $tag = empty($gRed) ? $tagCheia : 'pAliqEfet';
        $campo = $this->primeiroFilho($origem, $tag) ?: $origem->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        // Alíquotas são 3v2-4: até 4 casas (0,0723% não vira 0,07%), mínimo 2.
        $texto = number_format((float) $campo->nodeValue, 4, ',', '.');

        return preg_replace('/(,\d\d)0{1,2}$/', '$1', $texto);
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoNumero($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $direto = $this->primeiroFilho($node, $tag);
        $campo = $direto ?: $node->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }

        return number_format((float) $campo->nodeValue, 2, ',', '.');
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoQuantidade($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $campo = $this->primeiroFilho($node, $tag);
        if (empty($campo)) {
            $campo = $node->getElementsByTagName($tag)->item(0);
        }
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        $texto = number_format((float) $campo->nodeValue, 4, ',', '.');

        return rtrim(rtrim($texto, '0'), ',');
    }

    /**
     * @param \DOMNode|null $node
     * @param string $nome
     * @return \DOMElement|null
     */
    protected function primeiroFilho($node, $nome)
    {
        if (empty($node) || empty($node->childNodes)) {
            return null;
        }
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE && $child->localName === $nome) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @param string $crt
     * @return string
     */
    protected function rotuloCrt($crt)
    {
        $mapa = [
            '1' => '1 - Simples Nacional',
            '2' => '2 - Simples Nacional, excesso',
            '3' => '3 - Regime Normal',
            '4' => '4 - MEI',
        ];

        return isset($mapa[$crt]) ? $mapa[$crt] : (string) $crt;
    }

    /**
     * @param string $chave
     * @param string $padrao
     * @return string
     */
    protected function rotulo($chave, $padrao)
    {
        $rotulos = [
            'transporte.nome' => 'RAZÃO SOCIAL',
            'transporte.frete' => 'FRETE POR CONTA',
        ];

        return isset($rotulos[$chave]) ? $rotulos[$chave] : $padrao;
    }

    /**
     * Informações complementares e reservado ao fisco dividem o que sobra do QR Code.
     *
     * @return float
     */
    protected function calculoEspacoVericalDadosAdicionais()
    {
        $this->wAdic = round($this->larguraDadosAdicionais() * 0.58, 0);

        return max(parent::calculoEspacoVericalDadosAdicionais(), self::ALTURA_MIN_QR);
    }

    /**
     * @return float
     */
    protected function larguraDadosAdicionais()
    {
        return parent::larguraDadosAdicionais() - self::LARGURA_QR - 1;
    }

    /**
     * Quando os quadros da folha 1 invadem a área de dados adicionais (ex.: paisagem com todos os
     * quadros), adia dados adicionais e QR Code para o fim da última folha.
     *
     * @return bool
     */
    protected function podeAdiarDadosAdicionais()
    {
        return true;
    }

    /**
     * Dados adicionais da Danfe e, à direita, o quadro do QR Code de consulta.
     *
     * @param float $x
     * @param float $y
     * @param float $h
     * @return float
     */
    protected function dadosAdicionais($x, $y, $h)
    {
        $wAdicAnterior = $this->wAdic;
        $this->wAdic = round($this->larguraDadosAdicionais() * 0.58, 0);
        $fim = parent::dadosAdicionais($x, $y, $h);
        $this->wAdic = $wAdicAnterior;
        $this->quadroQrCode($x + $this->larguraDadosAdicionais() + 1, $this->yDadosAdicionais($h), $h);

        return $fim;
    }

    /**
     * Título na linha de "DADOS ADICIONAIS" e quadro alinhado, no topo e na base, com
     * informações complementares e reservado ao fisco.
     *
     * @param float $x
     * @param float $y linha do título
     * @param float $h altura do quadro, a mesma dos dados adicionais
     * @return void
     */
    protected function quadroQrCode($x, $y, $h)
    {
        $w = self::LARGURA_QR;
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, 8, 'QR CODE', $aFont, 'T', 'C', 0, '');
        $y += 3;
        $this->pdf->textBox($x, $y, $w, $h);
        $url = $this->urlQrCode();
        if ($url === '') {
            return;
        }
        $lado = min($w - 2, $h - 2);
        $png = (new Barcode())
            ->getBarcodeObj('QRCODE,M', $url, -4, -4, 'black', [-2, -2, -2, -2])
            ->setBackgroundColor('white')
            ->getPngData();
        $this->pdf->image(
            'data://text/plain;base64,' . base64_encode($png),
            $x + ($w - $lado) / 2,
            $y + ($h - $lado) / 2,
            $lado,
            $lado,
            'PNG'
        );
    }

    /**
     * URL de consulta pública montada com a chave de acesso.
     *
     * @return string
     */
    protected function urlQrCode()
    {
        $chave = preg_replace('/\D/', '', (string) $this->infNFe->getAttribute('Id'));
        if (strlen($chave) !== 44) {
            return '';
        }
        if ($this->urlConsultaQrCode !== null) {
            return $this->urlConsultaQrCode === '' ? '' : $this->urlConsultaQrCode . $chave;
        }
        $base = $this->getTagValue($this->ide, 'tpAmb') === '2'
            ? self::URL_QR_HOMOLOGACAO
            : self::URL_QR_PRODUCAO;

        return $base . $chave;
    }

    /**
     * Rodapé sem data/hora de impressão; mantém os créditos do integrador e "Powered by"
     * quando configurados via creditsIntegratorFooter().
     *
     * @param float $x
     * @return void
     */
    protected function rodape($x)
    {
        $creditos = trim((string) $this->creditos);
        if ($creditos === '' && !$this->powered) {
            return;
        }
        $y = $this->yRodape();
        if ($this->orientacao === 'P' || $this->paginaAtual > 1) {
            $w = $this->wPrint;
            $x = $this->margesq;
        } else {
            $w = $this->wPrint - $this->wCanhoto;
            $x = $this->margesq + $this->wCanhoto;
        }
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => 'I'];
        if ($creditos !== '') {
            $this->pdf->textBox($x, $y, $w, 0, $creditos, $aFont, 'T', 'L', false);
        }
        if ($this->powered) {
            $this->pdf->textBox($x, $y, $w, 0, 'Powered by NFePHP®', $aFont, 'T', 'R', false, '');
        }
    }

    /**
     * @param int|string $pag
     * @return float
     */
    protected function larguraUtil($pag)
    {
        if ($this->orientacao === 'P' || (int) $pag !== 1) {
            return $this->wPrint;
        }

        return $this->wPrint - $this->wCanhoto;
    }
}
