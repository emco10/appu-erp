<?php
require_once __DIR__.'/../plugins/fpdf/fpdf.php';

/** Shared A4 layout for saved offers, sales orders and purchase orders. */
final class AppSalesCopyPdf extends FPDF
{
    private const INK=[20,45,56], MUTED=[69,92,102], LIGHT=[242,246,247], RULE=[213,224,227], ACCENT=[204,82,10];
    private const END=269, WIDTHS=[11,77,19,27,18,30];
    private array $doc;
    private array $company;
    private bool $purchase;

    public function __construct(array $copy)
    {
        parent::__construct('P','mm','A4');
        $this->doc=$copy['doc'];
        $this->company=$copy['company'];
        $this->purchase=!empty($this->doc['purchase']);
        $this->SetMargins(14,12,14);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetTitle($this->doc['label'].' '.$this->doc['number'],true);
        $this->SetAuthor($this->company['legal_name'],true);
    }

    private function encode(string $text): string
    {
        return (string)iconv('UTF-8','Windows-1252//TRANSLIT',trim(preg_replace('/\s+/u',' ',$text)));
    }

    private function label(float $x,float $y,float $w,string $text,float $size=9,string $style='',string $align='L',array $color=self::INK): void
    {
        $this->SetTextColor(...$color);
        $this->SetFont('Arial',$style,$size);
        $s=$this->encode($text);
        $width=$this->GetStringWidth($s);
        if ($width>$w-2) $this->SetFontSize($size*($w-2)/$width);
        $this->SetXY($x,$y);
        $this->Cell($w,5,$s,0,0,$align);
    }

    private function block(float $x,float $y,float $w,string $text,float $size=9,string $style='',array $color=self::INK): float
    {
        $this->SetTextColor(...$color);
        $this->SetFont('Arial',$style,$size);
        $this->SetXY($x,$y);
        $this->MultiCell($w,$size*0.48,$this->encode($text),0,'L');
        return $this->GetY();
    }

    private function bar(float $x,float $y,float $w,float $h,array $color): void
    {
        $this->SetFillColor(...$color);
        $this->Rect($x,$y,$w,$h,'F');
    }

    private function dateLabel(?string $date): string
    {
        return $date && $date!=='0000-00-00'?implode('/',array_reverse(explode('-',substr($date,0,10)))):'Por definir';
    }

    public function Header(): void
    {
        $c=$this->company;
        $d=$this->doc;
        $this->SetDrawColor(...self::RULE);
        $this->bar(14,10,17,1.2,[245,123,19]);
        $this->bar(31,10,165,1.2,self::INK);
        if ($this->PageNo()===1) {
            $this->Image(__DIR__.'/../img/appu-logo-oficial.jpg',14,17,35);
            $y=$this->block(53,16,76,$c['legal_name'],10.5,'B');
            $this->label(53,$y+0.6,76,'RUC  '.$c['tax_id'],9,'B','L',self::MUTED);
            $y=$this->block(53,$y+6.4,76,(string)$c['address'],8.5,'',self::MUTED);
            $this->label(129,16,67,$d['label'],19,'B','R');
            $this->label(129,24,67,'N° '.$d['number'],13,'B','R',self::ACCENT);
            $this->label(129,31,67,mb_strtoupper((string)$d['state'],'UTF-8'),8.5,'B','R',self::MUTED);
            $y=max(42,$y+5);
            $this->Line(14,$y,196,$y);
            $y+=4;
            $this->label(14,$y,100,$this->purchase?'PROVEEDOR':'CLIENTE',8,'B','L',self::ACCENT);
            $bottom=$this->block(14,$y+6,99,(string)$d['customer'],11.5,'B');
            $this->label(14,$bottom+0.7,99,($this->purchase?'Código':'RUC / DNI').'   '.($d['ruc']?:'Sin registro'),9);
            $bottom=$this->block(14,$bottom+6.5,99,(string)$d['address'],9,'',self::MUTED);
            $days=(int)$d['payment_days'];
            $this->bar(119,$y-1,77,28,self::LIGHT);
            $row=$y+1;
            foreach (['Emisión'=>$this->dateLabel($d['issued']),'Entrega'=>$this->dateLabel($d['delivery_date']),
                'Pago'=>$days>0?'Crédito a '.$days.' días':'Contado','Moneda'=>$d['currency']] as $key=>$value) {
                $this->label(122,$row,24,$key,8.5,'','L',self::MUTED);
                $this->label(146,$row,47,$value,9,'B','R');
                $row+=6.3;
            }
            $y=max($bottom+3,$y+30);
            if (!$this->purchase) {
                $this->label(14,$y,37,'Lugar de entrega',9,'B');
                $y=$this->block(51,$y+0.3,145,$d['shipping_address']?:'Por coordinar',9);
            }
            $y+=5;
        } else {
            $this->Image(__DIR__.'/../img/appu-logo-oficial.jpg',14,15,24);
            $this->label(43,15,90,$d['label'].'  ·  '.$d['number'],11,'B');
            $bottom=$this->block(43,21,151,(string)$d['customer'],8.5,'',self::MUTED);
            $this->label(136,15,60,(string)$d['state'].'  /  '.$d['currency'],9,'B','R',self::ACCENT);
            $y=max(32,$bottom+3);
        }
        $this->bar(14,$y,182,10,self::INK);
        $x=14;
        foreach (['N°','Artículo y descripción','Cant.','P. unitario','Dto.','Importe'] as $i=>$heading) {
            $w=self::WIDTHS[$i];
            $this->label($x+1,$y+2.5,$w-2,$heading,8.8,'B',$i<2?'L':'R',[255,255,255]);
            $x+=$w;
        }
        $this->SetY($y+10);
    }

    public function Footer(): void
    {
        $this->bar(14,274,182,0.35,self::RULE);
        $this->bar(14,274,17,0.7,[245,123,19]);
        $this->label(14,277,138,implode('  |  ',array_filter([$this->company['email'],$this->company['phone']])),9,'B');
        $this->label(14,282,138,'Documento comercial. No constituye comprobante de pago.',8,'','L',self::MUTED);
        $this->label(152,279,44,'Página '.$this->PageNo().' de {nb}',8.5,'B','R');
    }

    private function wrap(string $text,string $style): array
    {
        $this->SetFont('Arial',$style,$style?9.5:9);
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
        return rtrim(rtrim(number_format((float)$value,$places,'.',','),'0'),'.');
    }

    private function drawItem(array $line,int $index,bool $last): void
    {
        $text=$this->wrap(trim((string)$line['item_name'])?:'Artículo','B');
        if ($line['item_description']!==$line['item_name']) $text=array_merge($text,$this->wrap((string)$line['item_description'],''));
        $first=true;
        $reserve=$last?42:0;
        while ($text) {
            $needed=6+count($text)*4.6+$reserve;
            $space=self::END-$this->GetY();
            // Keep normal items together. Split oversized descriptions with a repeated line number.
            if ($space<11 || ($needed>$space && $needed<=221)) {
                $this->AddPage();
                $space=self::END-$this->GetY();
            }
            $capacity=(int)floor(($space-6)/4.6);
            if ($needed>$space && $capacity>=count($text)) $capacity=count($text)-1;
            if ($capacity<1) { $this->AddPage(); continue; }
            $part=array_splice($text,0,$capacity);
            $y=$this->GetY();
            $height=6+count($part)*4.6;
            $this->label(15,$y+2.8,9,(string)($index+1),8.5,'B','L',self::MUTED);
            if ($first) {
                $unit=(float)$line['item_unit_price'];
                $this->label(103,$y+2.8,17,$this->decimal($line['item_quantity']),9.5,'','R');
                $this->label(122,$y+2.8,25,number_format($unit,round($unit,2)===$unit?2:4,'.',','),9.5,'','R');
                $rate=(float)$line['item_discount_rate'];
                $this->label(149,$y+2.8,16,$rate?$this->decimal($rate).'%':'—',9,'','R',self::MUTED);
                $this->label(167,$y+2.8,28,number_format($line['amount'],2,'.',','),9.5,'B','R');
            }
            foreach ($part as $j=>[$s,$style]) {
                $this->SetTextColor(...($style?self::INK:self::MUTED));
                $this->SetFont('Arial',$style,$style?9.5:9);
                $this->SetXY(26,$y+2.8+4.6*$j);
                $this->Cell(75,5,$s);
            }
            $this->bar(14,$y+$height,182,0.22,self::RULE);
            $this->SetY($y+$height);
            $first=false;
            if ($text) $this->AddPage();
        }
    }

    public function render(array $lines): string
    {
        $this->AddPage();
        foreach (array_values($lines) as $i=>$line) $this->drawItem($line,$i,$i===count($lines)-1);
        $y=$this->GetY()+6;
        $d=$this->doc;
        $this->label(14,$y,93,'CONDICIONES',8,'B','L',self::ACCENT);
        $this->label(14,$y+6,93,'Precios unitarios e importes de línea sin IGV.',9);
        $this->block(14,$y+12,91,$this->purchase
            ? 'Indique el número de orden en los documentos de entrega y facturación.'
            : 'Para cualquier consulta, indique el número de este documento.',8.5,'',self::MUTED);
        foreach (['Subtotal'=>$d['total_sub'],'IGV'=>$d['total_tax'],'Descuento global'=>-$d['discount_value']] as $key=>$value) {
            if ($key==='Descuento global' && !$value) continue;
            $this->label(118,$y,35,$key,9.5);
            $this->label(153,$y,40,number_format($value,2,'.',','),10,'','R');
            $y+=6.7;
        }
        $this->bar(115,$y+1,81,12,self::INK);
        $this->bar(115,$y+1,1.3,12,[245,123,19]);
        $this->label(118,$y+4.5,32,'Total '.$d['currency'],11,'B','L',[255,255,255]);
        $this->label(150,$y+4.5,43,number_format($d['total_net'],2,'.',','),13,'B','R',[255,255,255]);
        return $this->Output('S');
    }
}
