<?php
declare(strict_types=1);

/**
 * Local QR Model 2 encoder, restricted to version 10-L, byte mode (271 bytes).
 * ISO/IEC 18004 layout; 274 data and 72 error-correction codewords in four blocks.
 * No requests to third parties, image extensions, or dependencies at runtime.
 */
const LP_QR_SIZE = 57;
const LP_QR_MAX_BYTES = 271;

function lp_qr_bits(array &$bits,int $value,int $width): void {
    for ($i=$width-1;$i>=0;$i--) $bits[]=($value>>$i)&1;
}
function lp_qr_gf(int $a,int $b): int {
    $result=0;
    for ($i=0;$i<8;$i++) {
        if ($b&1) $result^=$a;
        $b>>=1;
        $a=($a<<1)^(($a&128)?0x11d:0);
    }
    return $result;
}
function lp_qr_rs(array $data,int $degree): array {
    $polynomial=[1];
    $root=1;
    for ($i=0;$i<$degree;$i++) {
        $next=array_fill(0,count($polynomial)+1,0);
        foreach ($polynomial as $j=>$coefficient) {
            $next[$j]^=$coefficient;
            $next[$j+1]^=lp_qr_gf($coefficient,$root);
        }
        $polynomial=$next;
        $root=lp_qr_gf($root,2);
    }
    $work=array_merge($data,array_fill(0,$degree,0));
    for ($i=0;$i<count($data);$i++) {
        $factor=$work[$i];
        if ($factor!==0) foreach ($polynomial as $j=>$coefficient) {
            $work[$i+$j]^=lp_qr_gf($factor,$coefficient);
        }
    }
    return array_slice($work,-$degree);
}
function lp_qr_codewords(string $payload): array {
    $length=strlen($payload);
    if ($length===0 || $length>LP_QR_MAX_BYTES) throw new InvalidArgumentException('QR payload exceeds supported byte capacity.');
    $bits=[];
    lp_qr_bits($bits,4,4); // Byte mode.
    lp_qr_bits($bits,$length,16); // Versions 10–26 use a 16-bit byte count.
    foreach (unpack('C*',$payload) as $byte) lp_qr_bits($bits,$byte,8);
    lp_qr_bits($bits,0,min(4,2192-count($bits)));
    while (count($bits)%8!==0) $bits[]=0;
    $data=[];
    foreach (array_chunk($bits,8) as $octet) {
        $value=0;
        foreach ($octet as $bit) $value=($value<<1)|$bit;
        $data[]=$value;
    }
    for ($pad=0;count($data)<274;$pad++) $data[]=$pad%2===0?0xec:0x11;
    $blocks=[];$parity=[];$offset=0;
    foreach ([68,68,69,69] as $count) {
        $block=array_slice($data,$offset,$count);
        $blocks[]=$block;
        $parity[]=lp_qr_rs($block,18);
        $offset+=$count;
    }
    $out=[];
    for ($i=0;$i<69;$i++) foreach ($blocks as $block) if (isset($block[$i])) $out[]=$block[$i];
    for ($i=0;$i<18;$i++) foreach ($parity as $block) $out[]=$block[$i];
    return $out;
}
function lp_qr_mask(int $mask,int $x,int $y): bool {
    return match($mask) {
        0=>($x+$y)%2===0, 1=>$y%2===0, 2=>$x%3===0, 3=>($x+$y)%3===0,
        4=>(intdiv($y,2)+intdiv($x,3))%2===0,
        5=>($x*$y)%2+($x*$y)%3===0,
        6=>(($x*$y)%2+($x*$y)%3)%2===0,
        7=>(($x+$y)%2+($x*$y)%3)%2===0,
        default=>throw new InvalidArgumentException('Invalid QR mask')
    };
}
function lp_qr_format(array &$matrix,int $mask): void {
    $data=8|$mask; // L level = 01.
    $remainder=$data;
    for ($i=0;$i<10;$i++) $remainder=($remainder<<1)^(($remainder>>9)*0x537);
    $bits=(($data<<10)|$remainder)^0x5412;
    $bit=fn(int $i): int=>($bits>>$i)&1;
    $n=LP_QR_SIZE;
    for ($i=0;$i<=5;$i++) $matrix[$i][8]=$bit($i);
    $matrix[7][8]=$bit(6);$matrix[8][8]=$bit(7);$matrix[8][7]=$bit(8);
    for ($i=9;$i<15;$i++) $matrix[8][14-$i]=$bit($i);
    for ($i=0;$i<8;$i++) $matrix[8][$n-1-$i]=$bit($i);
    for ($i=8;$i<15;$i++) $matrix[$n-15+$i][8]=$bit($i);
    $matrix[$n-8][8]=1;
}
function lp_qr_function_modules(): array {
    $n=LP_QR_SIZE;
    $m=array_fill(0,$n,array_fill(0,$n,null));
    foreach ([[3,3],[$n-4,3],[3,$n-4]] as [$cx,$cy]) {
        for ($dy=-4;$dy<=4;$dy++) for ($dx=-4;$dx<=4;$dx++) {
            $x=$cx+$dx;$y=$cy+$dy;
            if ($x<0||$x>=$n||$y<0||$y>=$n) continue;
            $distance=max(abs($dx),abs($dy));
            $m[$y][$x]=($distance!==2&&$distance!==4)?1:0;
        }
    }
    foreach ([6,28,50] as $cy) foreach ([6,28,50] as $cx) {
        if (($cx===6&&($cy===6||$cy===50))||($cx===50&&$cy===6)) continue;
        for ($dy=-2;$dy<=2;$dy++) for ($dx=-2;$dx<=2;$dx++)
            $m[$cy+$dy][$cx+$dx]=max(abs($dx),abs($dy))===1?0:1;
    }
    for ($i=8;$i<$n-8;$i++) {
        if ($m[6][$i]===null) $m[6][$i]=($i%2===0)?1:0;
        if ($m[$i][6]===null) $m[$i][6]=($i%2===0)?1:0;
    }
    lp_qr_format($m,0);
    $version=10;$remainder=$version;
    for ($i=0;$i<12;$i++) $remainder=($remainder<<1)^(($remainder>>11)*0x1f25);
    $bits=($version<<12)|$remainder;
    for ($i=0;$i<18;$i++) {
        $x=$n-11+$i%3;$y=intdiv($i,3);
        $m[$y][$x]=$m[$x][$y]=($bits>>$i)&1;
    }
    return $m;
}
function lp_qr_penalty(array $matrix): int {
    $n=LP_QR_SIZE;$score=0;$dark=0;
    for ($i=0;$i<$n;$i++) {
        $row='';$column='';
        for ($j=0;$j<$n;$j++) {
            $row.=(string)$matrix[$i][$j];$column.=(string)$matrix[$j][$i];
            $dark+=$matrix[$i][$j];
            if ($i>0&&$j>0&&$matrix[$i][$j]===$matrix[$i-1][$j]&&$matrix[$i][$j]===$matrix[$i][$j-1]&&$matrix[$i][$j]===$matrix[$i-1][$j-1]) $score+=3;
        }
        foreach ([$row,$column] as $line) {
            preg_match_all('/0{5,}|1{5,}/',$line,$runs);
            foreach ($runs[0] as $run) $score+=strlen($run)-2;
            // Finder-like patterns with four light modules on either side.
            $score+=40*(substr_count($line,'00001011101')+substr_count($line,'10111010000'));
        }
    }
    return $score+10*intdiv(abs($dark*20-$n*$n*10),$n*$n);
}
function lp_qr_matrix(string $payload,?int $fixedMask=null): array {
    $bits=[];
    foreach (lp_qr_codewords($payload) as $word) lp_qr_bits($bits,$word,8);
    $base=lp_qr_function_modules();$n=LP_QR_SIZE;$best=null;$bestScore=PHP_INT_MAX;
    foreach ($fixedMask===null?range(0,7):[$fixedMask] as $mask) {
        $matrix=$base; $index=0; $up=true;
        for ($right=$n-1;$right>=1;$right-=2) {
            if ($right===6) $right=5;
            for ($v=0;$v<$n;$v++) {
                $y=$up?$n-1-$v:$v;
                for ($offset=0;$offset<2;$offset++) {
                    $x=$right-$offset;
                    if ($base[$y][$x]!==null) continue;
                    $matrix[$y][$x]=($bits[$index]??0)^(lp_qr_mask($mask,$x,$y)?1:0);
                    $index++;
                }
            }
            $up=!$up;
        }
        if ($index!==count($bits)) throw new LogicException('Unexpected QR data module count.');
        lp_qr_format($matrix,$mask);
        $score=lp_qr_penalty($matrix);
        if ($score<$bestScore) {$best=$matrix;$bestScore=$score;}
    }
    return $best;
}
function lp_qr_svg(string $payload): string {
    $matrix=lp_qr_matrix($payload);
    $path='';
    foreach ($matrix as $y=>$row) foreach ($row as $x=>$dark) {
        if ($dark) $path.='M'.($x+4).' '.($y+4).'h1v1h-1z';
    }
    $extent=LP_QR_SIZE+8;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$extent.' '.$extent.'" shape-rendering="crispEdges"><rect width="'.$extent.'" height="'.$extent.'" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
}
