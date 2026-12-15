<?php
declare(strict_types=1);
namespace App\Needs;
final class NeedAmounts {
    public static function quantity(string $value): string {
        if (!preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,3}))?$/D',$value,$m)) throw new \InvalidArgumentException('Quantité invalide.');
        $v=(ltrim($m[1],'0')?:'0').'.'.str_pad($m[2]??'',3,'0');
        if ($v==='0.000') throw new \InvalidArgumentException('Quantité positive requise.');
        return $v;
    }
    public static function price(string $value): string {
        if (!preg_match('/^[0-9]{1,10}$/D',$value)) throw new \InvalidArgumentException('Prix entier requis.');
        return (ltrim($value,'0')?:'0').'.00';
    }
    public static function line(string $quantity,?string $price): ?string {
        $q=self::quantity($quantity); if ($price===null) return null;
        $p=self::price($price);
        $a=strrev(str_replace('.','',$q)); $b=strrev(substr($p,0,-3));
        $d=array_fill(0,strlen($a)+strlen($b)+1,0);
        for($i=0;$i<strlen($a);$i++) for($j=0;$j<strlen($b);$j++) $d[$i+$j]+=(int)$a[$i]*(int)$b[$j];
        $d[2]+=5;
        for($i=0;$i<count($d)-1;$i++){ $d[$i+1]+=intdiv($d[$i],10); $d[$i]%=10; }
        $c=ltrim(implode('',array_reverse(array_slice($d,3))),'0')?:'0';
        if(strlen($c)>16) throw new \OverflowException('Montant trop élevé.');
        return $c.'.00';
    }
    public static function total(array $lines): array {
        $sum=0; $complete=$lines!==[];
        foreach($lines as $line){ if($line===null){$complete=false;continue;} if(!is_string($line)||!preg_match('/^[0-9]{1,16}\.00$/D',$line)) throw new \InvalidArgumentException('Montant invalide.'); $sum+=(int)substr($line,0,-3); if($sum>9999999999999999) throw new \OverflowException('Total trop élevé.'); }
        return ['known_total'=>$sum.'.00','amount_complete'=>$complete?1:0];
    }
}
