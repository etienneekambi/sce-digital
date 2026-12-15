<?php
declare(strict_types=1);
namespace App\Needs;
final class NeedAmounts {
    private static function scaled(string $value,int $whole,int $scale): string {
        if (!preg_match('/^([0-9]{1,'.$whole.'})(?:\.([0-9]{1,'.$scale.'}))?$/D',$value,$m)) throw new \InvalidArgumentException('Invalid decimal');
        return (ltrim($m[1],'0') ?: '0').'.'.str_pad($m[2]??'', $scale,'0');
    }
    public static function quantity(string $value): string {
        $v=self::scaled($value,7,3); if ($v==='0.000') throw new \InvalidArgumentException('Quantity must be positive'); return $v;
    }
    public static function price(string $value): string { return self::scaled($value,10,2); }
    public static function line(string $quantity,?string $price): ?string {
        $q=self::quantity($quantity); if ($price===null) return null; $p=self::price($price);
        // Multiply digit strings, then round half up from 5 to 2 decimal places.
        $a=strrev(str_replace('.','',$q)); $b=strrev(str_replace('.','',$p)); $digits=array_fill(0,strlen($a)+strlen($b)+1,0);
        for($i=0;$i<strlen($a);$i++) for($j=0;$j<strlen($b);$j++) $digits[$i+$j]+=(int)$a[$i]*(int)$b[$j];
        $digits[2]+=5;
        for($i=0;$i<count($digits)-1;$i++){ $digits[$i+1]+=intdiv($digits[$i],10); $digits[$i]%=10; }
        $c=ltrim(implode('',array_reverse(array_slice($digits,3))),'0') ?: '0';
        if(strlen($c)>18) throw new \OverflowException('Amount exceeds storage precision');
        $c=str_pad($c,3,'0',STR_PAD_LEFT); return substr($c,0,-2).'.'.substr($c,-2);
    }
}
