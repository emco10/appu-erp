<?php
require_once __DIR__.'/../plugins/fpdf/fpdf.php';

final class AppSalesCopyPdf extends FPDF
{
    private array $doc;
    private array $company;
    private const WIDTHS=[10,76,22,28,19,29];

    public function __construct(array $copy)
    {
        parent::__construct('P','mm','A4');
        $this->doc=$copy['doc'];
        $this->company=$copy['company'];
        $this->SetMargins(13,12,13);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetTitle($this->doc['label'].' '.$this->doc['number'],true);
    }

    private function encode(string $text): string
    {
        return (string)iconv('UTF-8','Windows-1252//TRANSLIT',trim(preg_replace('/\s+/u',' ',$text)));
    }

    private function label(float $x,float $y,float $w,string $text,float $size=9,string $style='',string $align='L'): void
    {
        $s=$this->encode($text);
        $this->SetFont('Arial',$style,$size);
        $width=$this->GetStringWidth($s);
        if ($width>$w-2) $this->SetFontSize($size*($w-2)/$width);
        $this->SetXY($x,$y);
        $this->Cell($w,5,$s,0,0,$align);
    }

    private function dateLabel(?string $date): string
    {
        return $date && $date!=='0000-00-00'?implode('/',array_reverse(explode('-',substr($date,0,10)))):'Por definir';
    }

    public function Header(): void
    {
        $c=$this->company;
        $d=$this->doc;
        $this->SetFillColor(27,48,57);
        $this->Rect(0,0,210,3,'F');
        $this->SetFillColor(212,100,35);
        $this->Rect(157,0,53,3,'F');
        $this->SetTextColor(27,48,57);
        $this->Image(__DIR__.'/../img/appu-logo-oficial.jpg',13,11,30);
        $this->label(46,10,88,$c['legal_name'],11,'B');
        $this->label(46,16,88,'RUC '.$c['tax_id'],9);
        $this->label(46,21,88,(string)$c['address'],8);
        $this->label(134,10,63,$d['label'],16,'B','R');
        $this->label(134,18,63,(string)$d['number'],12,'B','R');
        $this->SetTextColor(171,69,17);
        $this->label(134,24,63,(string)$d['state'],9,'B','R');
        $this->SetFillColor(241,245,246);
        $this->Rect(13,33,184,29,'F');
        $this->SetTextColor(61,83,93);
        $this->label(16,35,96,'CLIENTE',8,'B');
        $this->SetTextColor(27,48,57);
        $this->label(16,40,105,(string)$d['customer'],11,'B');
        $this->label(16,46,105,'RUC / DNI  '.($d['ruc']?:'Sin registro'),8);
        $this->label(16,52,105,(string)$d['address'],8);
        $days=(int)$d['payment_days'];
        $y=35;
        foreach (['Emisión'=>$this->dateLabel($d['issued']),'Entrega'=>$this->dateLabel($d['delivery_date']),
            'Pago'=>$days>0?'Crédito a '.$days.' días':'Contado','Moneda'=>$d['currency']] as $key=>$value) {
            $this->label(126,$y,23,$key,8,'B');
            $this->label(148,$y,46,$value,9,'','R');
            $y+=6;
        }
        $this->label(13,65,184,'Dirección de entrega: '.($d['shipping_address']?:'Por coordinar'),8);
        $this->SetFillColor(36,60,69);
        $this->Rect(13,74,184,9,'F');
        $this->SetTextColor(255);
        $x=13;
        foreach (['N°','Artículo / descripción','Cantidad','P. unitario','Dto.','Importe'] as $i=>$heading) {
            $w=self::WIDTHS[$i];
            $this->label($x,76,$w,$heading,8,'B',$i<2?'L':'R');
            $x+=$w;
        }
        $this->SetTextColor(27,48,57);
        $this->SetY(83);
    }

    public function Footer(): void
    {
        $this->SetDrawColor(193,208,211);
        $this->Line(13,275,197,275);
        $this->SetTextColor(68,90,99);
        $this->label(13,277,134,implode('  |  ',array_filter([$this->company['email'],$this->company['phone']])),8,'B');
        $this->label(13,282,145,'Documento comercial. No constituye comprobante de pago.',8);
        $this->label(153,279,44,'Página '.$this->PageNo().' de {nb}',8,'','R');
    }

    private function wrap(string $text,string $style): array
    {
        $this->SetFont('Arial',$style,9);
        $result=[];
        $s=$this->encode($text);
        while ($s!=='') {
            $n=0;
            while ($n<strlen($s) && $this->GetStringWidth(substr($s,0,$n+1))<=73) $n++;
            if ($n<strlen($s)) $n=strrpos(substr($s,0,$n+1),' ')?:$n;
            $result[]=[substr($s,0,$n),$style];
            $s=ltrim(substr($s,$n));
        }
        return $result;
    }

    private function decimal($value,int $places=4): string
    {
        $s=number_format((float)$value,$places,'.',',');
        return rtrim(rtrim($s,'0'),'.');
    }

    public function render(array $lines): string
    {
        $this->AddPage();
        foreach ($lines as $index=>$line) {
            $text=$this->wrap($line['item_name']?:'Artículo','B');
            if ($line['item_description']!==$line['item_name']) $text=array_merge($text,$this->wrap((string)$line['item_description'],''));
            $first=true;
            while ($text) {
                $height=5+count($text)*4.5;
                $reserve=$index===array_key_last($lines)?38:0;
                if ($this->GetY()+min(187,$height+$reserve)>270) $this->AddPage();
                $y=$this->GetY();
                $part=array_splice($text,0,$reserve?31:40);
                $height=5+count($part)*4.5;
                if ($index%2) { $this->SetFillColor(246,248,249); $this->Rect(13,$y,184,$height,'F'); }
                if ($first) {
                    $this->label(13,$y+2,10,(string)($index+1),8);
                    $this->label(99,$y+2,22,$this->decimal($line['item_quantity']),9,'','R');
                    $this->label(121,$y+2,28,number_format($line['item_unit_price'],round((float)$line['item_unit_price'],2)==$line['item_unit_price']?2:4,'.',','),9,'','R');
                    $this->label(149,$y+2,19,$this->decimal($line['item_discount_rate']).'%',8,'','R');
                    $this->label(168,$y+2,29,number_format($line['amount'],2,'.',','),9,'B','R');
                }
                foreach ($part as $j=>[$s,$style]) {
                    $this->SetFont('Arial',$style,9);
                    $this->SetXY(23,$y+2+4.5*$j);
                    $this->Cell(76,5,$s);
                }
                $this->SetY($y+$height);
                $first=false;
            }
        }
        if ($this->GetY()+38>270) $this->AddPage();
        $y=$this->GetY()+4;
        $d=$this->doc;
        $this->SetDrawColor(193,208,211);
        $this->Line(13,$y-2,197,$y-2);
        $this->label(13,$y,90,'Los precios unitarios se muestran sin IGV.',8);
        foreach (['Subtotal'=>$d['total_sub'],'IGV'=>$d['total_tax'],'Descuento global'=>-$d['discount_value']] as $key=>$value) {
            if ($key==='Descuento global' && !$value) continue;
            $this->label(113,$y,42,$key);
            $this->label(155,$y,42,number_format($value,2,'.',','),9,'','R');
            $y+=6;
        }
        $this->SetFillColor(27,48,57);
        $this->Rect(113,$y+1,84,11,'F');
        $this->SetTextColor(255);
        $this->label(115,$y+4,33,'Total '.$d['currency'],11,'B');
        $this->label(148,$y+4,47,number_format($d['total_net'],2,'.',','),12,'B','R');
        return $this->Output('S');
    }
}
