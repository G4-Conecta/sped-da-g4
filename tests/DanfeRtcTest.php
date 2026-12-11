<?php

namespace NFePHP\DA\Tests;

use NFePHP\DA\NFe\Danfe;
use NFePHP\DA\NFe\DanfeRtc;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class DanfeRtcTest extends TestCase
{
    public function testRenderDanfeRtc()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = (new DanfeRtc($xml))->render();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }

    public function testDanfeAtualContinuaRenderizando()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = (new Danfe($xml))->render();

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * Simples Nacional sem ICMS/IPI/IS no XML: as linhas fixas do modelo saem zeradas,
     * como recomenda a SEFAZ, e cada tributo fica na sua posição.
     */
    public function testItemSemOsGruposMostraAsLinhasFixasZeradas()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame([
            'bases' => ['ICMS 0,00', 'IBS/CBS 10,00', 'IS 0,00', 'IPI 0,00'],
            'aliquotas' => ['ICMS 0,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%'],
            'valores' => ['ICMS 0,00 / CBS 0,09', 'IBS UF 0,01 / IPI 0,00', 'IBS MUN 0,00 / IS 0,00'],
        ], $danfe->tributos(0));
    }

    /**
     * Com gRed a alíquota impressa é a efetiva (NT 2026.010, item 4.3).
     */
    public function testItemComReducaoMostraAliquotaEfetiva()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame(
            ['ICMS 0,00% / CBS 0,36%', 'IBS UF 0,04% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%'],
            $danfe->tributos(4)['aliquotas']
        );
    }

    /**
     * pAliqEfet é 3v2-4: a alíquota efetiva sai com até 4 casas, sem arredondar.
     */
    public function testAliquotaEfetivaComQuatroCasas()
    {
        $danfe = $this->danfe('nfe_rtc_aliquota_quatro_casas.xml');

        $this->assertSame(
            ['ICMS 0,00% / CBS 0,3575%', 'IBS UF 0,0423% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%'],
            $danfe->tributos(4)['aliquotas']
        );
    }

    /**
     * O par só divide a linha se couber na coluna em 6 pt; o que não cabe vai em duas linhas
     * sem deslocar os pares seguintes (IBS UF/IPI continua junto).
     */
    public function testParQueNaoCabeNaColunaVaiUmPorLinha()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame(
            ['ICMS 1.234.567,89', 'CBS 1.234.567,89', 'IBS UF 0,50 / IPI 50,00', 'IBS MUN 0,00 / IS 25,00'],
            $danfe->pares([
                ['ICMS', '1.234.567,89'],
                ['CBS', '1.234.567,89'],
                ['IBS UF', '0,50'],
                ['IPI', '50,00'],
                ['IBS MUN', '0,00'],
                ['IS', '25,00'],
            ])
        );
    }

    /**
     * O modelo da NT não tem a coluna do código, que o MOC não deixa suprimir: vai no início da descrição.
     */
    public function testCodigoDoProdutoNaDescricao()
    {
        $pdf = (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_itens.xml'))))->render();

        $this->assertStringContainsString('1564 - RTC TESTE CST000', (new Parser())->parseContent($pdf)->getText());
    }

    /**
     * Imune (CST 410) não tem gIBSCBS: as linhas fixas saem todas zeradas.
     */
    public function testItemImuneMostraAsLinhasFixasZeradas()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame([
            'bases' => ['ICMS 0,00', 'IBS/CBS 0,00', 'IS 0,00', 'IPI 0,00'],
            'aliquotas' => ['ICMS 0,00% / CBS 0,00%', 'IBS UF 0,00% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%'],
            'valores' => ['ICMS 0,00 / CBS 0,00', 'IBS UF 0,00 / IPI 0,00', 'IBS MUN 0,00 / IS 0,00'],
        ], $danfe->tributos(2));
    }

    /**
     * Com as quatro linhas fixas, cada item ocupa a mesma altura: seis itens com o quadro
     * do QR Code vão para duas folhas.
     */
    public function testNotaDeSeisItensEmDuasFolhas()
    {
        $pdf = (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_itens.xml'))))->render();
        $folhas = (new Parser())->parseContent($pdf)->getPages();

        $this->assertCount(2, $folhas);
        $this->assertStringContainsString('RTC TESTE CST830', $folhas[1]->getText());
    }

    /**
     * Regime normal: ICMS e IPI entram nos pares do modelo (ICMS/CBS, IBS UF/IPI, IBS MUN/IS).
     */
    public function testItemRegimeNormalSegueOsParesDoModelo()
    {
        $danfe = $this->danfe('nfe_rtc_regime_normal.xml');

        $this->assertSame([
            'bases' => ['ICMS 10,00', 'IBS/CBS 10,00', 'IS 0,00', 'IPI 10,00'],
            'aliquotas' => ['ICMS 20,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 10,00%', 'IBS MUN 0,00% / IS 0,00%'],
            'valores' => ['ICMS 2,00 / CBS 0,09', 'IBS UF 0,01 / IPI 1,00', 'IBS MUN 0,00 / IS 0,00'],
        ], $danfe->tributos(0));
    }

    /**
     * Monofasia ad valorem (CST 620): sem gIBSCBS as linhas fixas saem zeradas; base, alíquotas
     * e valores da monofasia vêm de gIBSCBSMono em linhas extras, e os totais vão para o bloco
     * IBS/CBS/IS (NT 2026.010, item 4.1).
     */
    public function testMonofasiaNoItemENoBlocoIbsCbs()
    {
        $danfe = $this->danfe('nfe_rtc_mono.xml');

        $this->assertSame([
            'bases' => ['ICMS 0,00', 'IBS/CBS 0,00', 'IS 0,00', 'IPI 0,00', 'MONO 620,00'],
            'aliquotas' => ['ICMS 0,00% / CBS 0,00%', 'IBS UF 0,00% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%', 'CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00%'],
            'valores' => ['ICMS 0,00 / CBS 0,00', 'IBS UF 0,00 / IPI 0,00', 'IBS MUN 0,00 / IS 0,00', 'CBS 5,58 / IBS UF 0,62', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '0,62'],
            ['VALOR DA CBS MONOFÁSICA', '5,58'],
        ], $danfe->mono());
        $this->assertSame([], $danfe->icms());
    }

    /**
     * Retido anteriormente: o XML só traz o valor retido, sem base nem alíquota.
     * gMono zerado nos totais não abre a linha da monofasia.
     */
    public function testMonofasiaRetidaAnteriormente()
    {
        $danfe = $this->danfe('nfe_rtc_mono_ret.xml');

        $this->assertSame([
            'bases' => ['ICMS 0,00', 'IBS/CBS 0,00', 'IS 0,00', 'IPI 0,00'],
            'aliquotas' => ['ICMS 0,00% / CBS 0,00%', 'IBS UF 0,00% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%'],
            'valores' => ['ICMS 0,00 / CBS 0,00', 'IBS UF 0,00 / IPI 0,00', 'IBS MUN 0,00 / IS 0,00', 'CBS RET ANT 2,15', 'IBS RET ANT 0,24'],
        ], $danfe->tributos(0));
        $this->assertSame([], $danfe->mono());
    }

    /**
     * Monofasia ad rem (combustíveis): base em quantidade e alíquota em R$ por unidade.
     * O par que não cabe na coluna vai um por linha, sem encolher a fonte.
     */
    public function testMonofasiaAdRem()
    {
        $danfe = $this->danfe('nfe_rtc_mono_adrem.xml');

        $this->assertSame([
            'bases' => ['ICMS 0,00', 'IBS/CBS 0,00', 'IS 0,00', 'IPI 0,00', 'MONO 1.000 L', 'RETEN 500 L'],
            'aliquotas' => [
                'ICMS 0,00% / CBS 0,00%', 'IBS UF 0,00% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%',
                'CBS R$ 1,0530/L / IBS R$ 0,1170/L',
                'CBS RETEN R$ 1,0530/L',
                'IBS RETEN R$ 0,1170/L',
            ],
            'valores' => [
                'ICMS 0,00 / CBS 0,00', 'IBS UF 0,00 / IPI 0,00', 'IBS MUN 0,00 / IS 0,00',
                'CBS 1.053,00 / IBS 117,00',
                'CBS RETEN 526,50',
                'IBS RETEN 58,50',
                'CBS RET ANT 90,00',
                'IBS RET ANT 10,00',
            ],
        ], $danfe->tributos(0));
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '117,00'],
            ['VALOR DA CBS MONOFÁSICA', '1.053,00'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '58,50'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '526,50'],
        ], $danfe->mono());
    }

    /**
     * Nota com todos os quadros: ICMS ST, FCP, DIFAL, IPI, IS, ISSQN, monofasia de ICMS e
     * de IBS/CBS com retenção, fatura, transporte e volumes. Com o QR Code e a linha do total
     * da nota do modelo, os dois últimos itens vão para a folha 2.
     */
    public function testNotaCompletaPreencheOsCamposCondicionados()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame([
            ['VALOR DO FCP', '2,40'],
            ['VALOR DO FCP RETIDO POR ST', '3,36'],
            ['VALOR DO DIFAL NA UF DE DESTINO', '42,00'],
            ['VALOR DO FCP NA UF DE DESTINO', '10,50'],
            ['BC DO ICMS MONOFÁSICO', '1.000'],
            ['VALOR DO ICMS MONOFÁSICO', '1.120,00'],
            ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', '500'],
            ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO', '560,00'],
        ], $danfe->icms());
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '6,00'],
            ['VALOR DA CBS MONOFÁSICA', '54,00'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '3,00'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '27,00'],
        ], $danfe->mono());
        $this->assertSame([
            'bases' => ['ICMS 525,00', 'IBS/CBS 500,00', 'IS 500,00', 'IPI 500,00'],
            'aliquotas' => ['ICMS 12,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 10,00%', 'IBS MUN 0,00% / IS 5,00%'],
            'valores' => ['ICMS 63,00 / CBS 4,50', 'IBS UF 0,50 / IPI 50,00', 'IBS MUN 0,00 / IS 25,00'],
        ], $danfe->tributos(0));
        $this->assertSame([
            'bases' => ['ICMS 0,00', 'IBS/CBS 0,00', 'IS 0,00', 'IPI 0,00', 'MONO 6.000,00', 'RETEN 3.000,00'],
            'aliquotas' => [
                'ICMS 0,00% / CBS 0,00%', 'IBS UF 0,00% / IPI 0,00%', 'IBS MUN 0,00% / IS 0,00%',
                'CBS 0,90% / IBS UF 0,10%',
                'IBS MUN 0,00%',
                'CBS RETEN 0,90%',
                'IBS RETEN 0,10%',
            ],
            'valores' => [
                'ICMS 0,00 / CBS 0,00', 'IBS UF 0,00 / IPI 0,00', 'IBS MUN 0,00 / IS 0,00',
                'CBS 54,00 / IBS UF 6,00',
                'IBS MUN 0,00',
                'CBS RETEN 27,00',
                'IBS RETEN 3,00',
            ],
        ], $danfe->tributos(2));

        $pdf = (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_completa.xml'))))->render();
        $folhas = (new Parser())->parseContent($pdf)->getPages();
        $this->assertCount(2, $folhas);
        $this->assertStringContainsString('PRODUTO TRIBUTADO INTEGRAL', $folhas[0]->getText());
        $this->assertStringContainsString('OLEO DIESEL S10', $folhas[1]->getText());
    }

    /**
     * Paisagem (tpImp=2, leiaute alternativo da NT): os quadros não cabem com os itens nem com
     * os dados adicionais na folha 1; a grade e os dados adicionais (com QR Code) vão para a
     * folha 2, sem nada desenhado por cima do transportador, e o ISSQN vem antes do transportador.
     */
    public function testPaisagemComTodosOsQuadrosLevaOsItensParaAFolhaSeguinte()
    {
        $pdf = (new DanfeRtc($this->paisagem('nfe_rtc_completa.xml')))->render();
        $folhas = (new Parser())->parseContent($pdf)->getPages();

        $this->assertCount(2, $folhas);
        $folha1 = $folhas[0]->getText();
        $folha2 = $folhas[1]->getText();
        $this->assertStringContainsString('Folha 1/2', $folha1);
        $this->assertStringNotContainsString('DADOS DOS PRODUTOS', $folha1);
        $this->assertStringNotContainsString('DADOS ADICIONAIS', $folha1);
        $this->assertStringNotContainsString('QR CODE', $folha1);
        $this->assertLessThan(strpos($folha1, 'TRANSPORTADOR'), strpos($folha1, 'CÁLCULO DO ISSQN'));
        $this->assertStringContainsString('Folha 2/2', $folha2);
        $this->assertStringContainsString('SERVICO DE INSTALACAO', $folha2);
        $this->assertStringContainsString('DADOS ADICIONAIS', $folha2);
        $this->assertStringContainsString('QR CODE', $folha2);
    }

    /**
     * Quando os dados adicionais são adiados e os itens enchem a folha 2 sem deixar espaço
     * para o quadro de dados adicionais e QR Code, eles vão para uma folha extra com contagem exata.
     */
    public function testPaisagemDadosAdicionaisAdiadosAbremFolhaExtraQuandoFolhaDoisEstaCheia()
    {
        $xml = $this->paisagem('nfe_rtc_completa.xml');
        preg_match('#<det nItem="1">.*?</det>#s', $xml, $detMatch);
        $extras = '';
        for ($i = 5; $i <= 10; $i++) {
            $extras .= str_replace('nItem="1"', 'nItem="' . $i . '"', $detMatch[0]);
        }
        $xml = str_replace('<total>', $extras . '<total>', $xml);

        $pdf = (new DanfeRtc($xml))->render();
        $folhas = (new Parser())->parseContent($pdf)->getPages();

        $this->assertCount(3, $folhas);
        $this->assertStringContainsString('Folha 1/3', $folhas[0]->getText());
        $this->assertStringNotContainsString('DADOS ADICIONAIS', $folhas[0]->getText());
        $this->assertStringNotContainsString('DADOS ADICIONAIS', $folhas[1]->getText());
        $this->assertStringContainsString('Folha 3/3', $folhas[2]->getText());
        $this->assertStringContainsString('DADOS ADICIONAIS', $folhas[2]->getText());
        $this->assertStringContainsString('QR CODE', $folhas[2]->getText());
    }

    /**
     * Quando rótulo e valor excedem a largura da coluna (ex.: fonte Arial com valor na casa dos
     * bilhões em BASES DE CÁLCULO), imprime em uma única caixa sem sobrepor rótulo e valor.
     */
    public function testLinhaPontilhadaSemEspacoNaoSobrepoeRotuloEValor()
    {
        $xml = preg_replace(
            '#<vBC>[^<]+</vBC>#',
            '<vBC>9999999999.99</vBC>',
            file_get_contents($this->fixture('nfe_rtc_completa.xml'))
        );
        $danfe = new DanfeRtc($xml);
        $danfe->setDefaultFont('arial');
        $texto = (new Parser())->parseContent($danfe->render())->getText();

        $this->assertStringContainsString('IBS/CBS 9.999.999.999,99', $texto);
    }

    /**
     * Paisagem: com margem de 2 mm (printParameters), a grade da folha 1 desce até os dados
     * adicionais (um dos seis itens); com a margem padrão de 6 mm, os itens começam na folha 2
     * e não reserva espaço para as formas de pagamento sem exibirTextoFatura.
     */
    public function testPaisagemAproveitaAFolhaUm()
    {
        $danfe = new DanfeRtc($this->paisagem('nfe_rtc_itens.xml'));
        $danfe->printParameters('', 'A4', 2, 2);
        $folhas = (new Parser())->parseContent($danfe->render())->getPages();

        $this->assertCount(2, $folhas);
        $this->assertStringContainsString('RTC TESTE CST000', $folhas[0]->getText());
        $this->assertStringContainsString('RTC TESTE CST200', $folhas[1]->getText());
    }

    /**
     * Mais de 15 duplicatas viram uma linha de aviso (10 mm), mas a Danfe reserva 12 mm por grupo
     * de 7 (36 mm): a folha 1 usa a altura real que sobra (4 itens, em vez de apenas 2).
     */
    public function testAvisoDeDuplicatasUsaAAlturaQueSobra()
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_itens.xml'));
        $comAviso = (new Parser())->parseContent((new DanfeRtc($this->comDuplicatas($xml, 16)))->render())->getPages();

        $this->assertStringContainsString('Existem mais de 15 duplicatas', $comAviso[0]->getText());
        $this->assertCount(4, $this->itensDaFolha($comAviso[0]));
        $this->assertSame(['RTC TESTE CST510'], array_slice($this->itensDaFolha($comAviso[0]), -1));
    }

    /**
     * Margem padrão de 6 mm nas 4 bordas (inclusive rodapé e dados adicionais), ajustável via
     * printParameters().
     */
    public function testMargemPadraoDeSeisMilimetrosNasQuatroBordas()
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_minimo.xml'));
        $danfe = new class ($xml) extends DanfeRtc {
            public function margens()
            {
                return [
                    'sup' => $this->margsup,
                    'inf' => $this->marginf,
                    'esq' => $this->margesq,
                    'yRodape' => $this->yRodape(),
                    'yAdic' => $this->yDadosAdicionais(27),
                ];
            }
        };
        $danfe->render();
        $this->assertSame([
            'sup' => 6,
            'inf' => 6,
            'esq' => 6,
            'yRodape' => 289,
            'yAdic' => 259,
        ], $danfe->margens());

        $danfe->printParameters('', 'A4', 10, 10);
        $danfe->render();
        $this->assertSame([
            'sup' => 10,
            'inf' => 10,
            'esq' => 10,
            'yRodape' => 285,
            'yAdic' => 255,
        ], $danfe->margens());
    }

    private function itensDaFolha($folha)
    {
        preg_match_all('/RTC TESTE \w+/', $folha->getText(), $itens);

        return $itens[0];
    }

    /**
     * Fatura do modelo: cada duplicata em FATURA/DUPLICATA, VENCIMENTO e VALOR, três por linha.
     */
    public function testDuplicatasEmGrade()
    {
        $xml = $this->comDuplicatas(file_get_contents($this->fixture('nfe_rtc_itens.xml')), 4);
        $texto = (new Parser())->parseContent((new DanfeRtc($xml))->render())->getText();

        $this->assertStringContainsString('FATURA / DUPLICATAS', $texto);
        $this->assertSame(4, substr_count($texto, 'FATURA/DUPLICATA'));
        $this->assertSame(4, substr_count($texto, 'VENCIMENTO'));
        $this->assertStringContainsString('01/12/2026', $texto);
    }

    /**
     * Cabeçalho do modelo: IE, IE do substituto e CNPJ, sem a inscrição municipal; destinatário
     * com FONE / FAX antes da UF; total da nota em linha própria; CST e CFOP rotulados no item.
     */
    public function testQuadrosNaOrdemDoModelo()
    {
        $texto = (new Parser())->parseContent(
            (new DanfeRtc(file_get_contents($this->fixture('nfe_rtc_minimo.xml'))))->render()
        )->getText();

        $this->assertStringNotContainsString('INSCRIÇÃO MUNICIPAL', $texto);
        $this->assertStringContainsString('INSCRIÇÃO ESTADUAL DO SUBSTITUTO TRIBUTÁRIO', $texto);
        $this->assertLessThan(strpos($texto, "\nUF\n"), strpos($texto, 'FONE / FAX'));
        $this->assertStringContainsString('TOTAL DOS PRODUTOS E TOTAL DA NOTA', $texto);
        $this->assertStringContainsString('VALOR TOTAL DA NOTA', $texto);
        $this->assertStringContainsString('CST 000', $texto);
        $this->assertStringContainsString('QR CODE', $texto);
    }

    /**
     * Sem dhSaiEnt a hora de saída fica em branco, em vez da hora da impressão.
     */
    public function testHoraDeSaidaSemATagFicaEmBranco()
    {
        $xml = preg_replace(
            '#<dhSaiEnt>[^<]*</dhSaiEnt>#',
            '',
            file_get_contents($this->fixture('nfe_rtc_minimo.xml'))
        );
        $texto = (new Parser())->parseContent((new DanfeRtc($xml))->render())->getText();

        $this->assertDoesNotMatchRegularExpression('#HORA DE SAÍDA\s*\n\d\d:\d\d#', $texto);
    }

    /**
     * Rodapé sem "Impresso em ..." e sem "Powered by NFePHP"; créditos do integrador e
     * "Powered by" ainda podem ser habilitados por creditsIntegratorFooter().
     */
    public function testRodapeSemPoweredBy()
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_minimo.xml'));
        $texto = (new Parser())->parseContent((new DanfeRtc($xml))->render())->getText();
        $this->assertStringNotContainsString('Impresso em', $texto);
        $this->assertStringNotContainsString('Powered by', $texto);

        $danfe = new DanfeRtc($xml);
        $danfe->creditsIntegratorFooter('Sistema Integrador', true);
        $textoComCreditos = (new Parser())->parseContent($danfe->render())->getText();
        $this->assertStringNotContainsString('Impresso em', $textoComCreditos);
        $this->assertStringContainsString('Sistema Integrador', $textoComCreditos);
        $this->assertStringContainsString('Powered by', $textoComCreditos);
    }

    /**
     * O QR Code aponta para a consulta pública com a chave de acesso, usando a URL de
     * homologação quando tpAmb=2 e a de produção quando tpAmb=1.
     */
    public function testUrlDoQrCodeComAChave()
    {
        $xmlHom = file_get_contents($this->fixture('nfe_rtc_minimo.xml'));
        $xmlProd = str_replace('<tpAmb>2</tpAmb>', '<tpAmb>1</tpAmb>', $xmlHom);
        $criar = function ($xml) {
            return new class ($xml) extends DanfeRtc {
                public function url()
                {
                    return $this->urlQrCode();
                }
            };
        };
        preg_match('/Id="NFe(\d{44})"/', $xmlHom, $id);

        $hom = $criar($xmlHom);
        $this->assertSame(
            'https://hom.nfe.fazenda.gov.br/portal/consultaRecaptcha.aspx?tipoConsulta=completa&nfe=' . $id[1],
            $hom->url()
        );

        $prod = $criar($xmlProd);
        $this->assertSame(
            'https://www.nfe.fazenda.gov.br/portal/consultaRecaptcha.aspx?tipoConsulta=completa&nfe=' . $id[1],
            $prod->url()
        );

        $hom->setUrlConsultaQrCode('https://exemplo.gov.br/consulta?chave=');
        $this->assertSame('https://exemplo.gov.br/consulta?chave=' . $id[1], $hom->url());

        $hom->setUrlConsultaQrCode('');
        $this->assertSame('', $hom->url());
    }

    private function comDuplicatas($xml, $quantidade)
    {
        $dups = '';
        for ($i = 1; $i <= $quantidade; $i++) {
            $dups .= sprintf('<dup><nDup>%03d</nDup><dVenc>2026-12-01</dVenc><vDup>1.00</vDup></dup>', $i);
        }

        return str_replace(
            '<pag>',
            '<cobr><fat><nFat>1</nFat><vOrig>' . $quantidade . '.00</vOrig><vDesc>0.00</vDesc><vLiq>'
                . $quantidade . '.00</vLiq></fat>' . $dups . '</cobr><pag>',
            $xml
        );
    }

    /**
     * infAdProd longo (lista de IMEIs) quebra em linhas mantendo os 6 pt, em vez de encolher
     * a fonte até caber numa linha só.
     */
    public function testInfAdProdLongoQuebraEmLinhas()
    {
        $imeis = [];
        for ($i = 10; $i <= 23; $i++) {
            $imeis[] = '3512345000000' . $i;
        }
        $xml = preg_replace(
            '#<vItem>#',
            '<infAdProd>' . implode('; ', $imeis) . '</infAdProd><vItem>',
            file_get_contents($this->fixture('nfe_rtc_itens.xml')),
            1
        );
        $texto = (new Parser())->parseContent((new DanfeRtc($xml))->render())->getText();

        $linhas = array_values(array_filter(explode("\n", $texto), function ($linha) {
            return strpos($linha, '35123450000') !== false;
        }));
        $this->assertGreaterThan(1, count($linhas));
        $this->assertStringContainsString('351234500000010', $linhas[0]);
        $this->assertStringNotContainsString('351234500000023', $linhas[0]);
    }

    private function paisagem($nome)
    {
        return preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>2</tpImp>', file_get_contents($this->fixture($nome)));
    }

    private function fixture($nome = 'nfe_rtc_minimo.xml')
    {
        return __DIR__ . '/fixtures/xml/' . $nome;
    }

    private function danfe($nome)
    {
        return new class (file_get_contents($this->fixture($nome))) extends DanfeRtc {
            public function tributos($i)
            {
                $this->render(); // os pares de tributo são medidos na fonte do PDF
                return array_map([$this, 'textos'], $this->tributosItem($this->det->item($i)));
            }

            public function pares(array $itens)
            {
                $this->render();
                $cols = $this->colunasItem($this->larguraUtil(1));
                return $this->textos($this->linhasEmPares($itens, $cols[7]));
            }

            /**
             * Linhas de segmentos [rótulo, valor] como texto: "ROTULO valor / ROTULO valor".
             */
            public function textos(array $linhas)
            {
                return array_map(function ($segmentos) {
                    return implode(' / ', array_map(function ($segmento) {
                        return $segmento[0] . ' ' . $segmento[1];
                    }, $segmentos));
                }, $linhas);
            }

            public function mono()
            {
                return $this->camposMonoOpcionais();
            }

            public function icms()
            {
                return $this->camposIcmsOpcionais();
            }
        };
    }
}
