<?php
declare(strict_types=1);
// Le jour anniversaire est la première date hors validité (règle FFA : moins d’un an).
function ppsExpiry(string $issued): string {
    $date=new DateTimeImmutable($issued,new DateTimeZone('Europe/Paris'));
    if($issued<'2026-01-15') return $date->modify('+3 months')->format('Y-m-d');
    $year=(int)$date->format('Y')+1; $month=(int)$date->format('m');
    $day=min((int)$date->format('d'),(int)(new DateTimeImmutable(sprintf('%04d-%02d-01',$year,$month)))->format('t'));
    return sprintf('%04d-%02d-%02d',$year,$month,$day);
}
// L’échéance imprimée sur le Pass est prioritaire. Les anciennes saisies restent utilisables.
function ppsStoredExpiry(?array $pps): ?string {
    if(!$pps) return null;
    if(!empty($pps['expires_on'])) return $pps['expires_on'];
    return !empty($pps['issued_on'])?ppsExpiry($pps['issued_on']):null;
}
function ppsStatus(?array $pps,string $date): string {
    $expiry=ppsStoredExpiry($pps);
    if(!$expiry) return 'missing';
    if(!empty($pps['issued_on'])&&$date<$pps['issued_on']) return 'before';
    if($date>=$expiry) return 'expired';
    return 'valid';
}
function ppsProfile(?array $row,string $today): ?array {
    $expiry=ppsStoredExpiry($row);
    if(!$expiry) return null;
    return ['number'=>$row['number'],'issuedOn'=>$row['issued_on']??null,'expiresOn'=>$expiry,'shareNumber'=>(bool)$row['share_number'],'status'=>ppsStatus($row,$today),'daysLeft'=>(int)(new DateTimeImmutable($today))->diff(new DateTimeImmutable($expiry))->format('%r%a')];
}
function ppsVoteInfo(array $vote,array $race,bool $isMe,bool $isReferent): array {
    if($vote['choice']!=='yes'||(!$isMe&&!$isReferent)) return [];
    $status=ppsStatus($vote,$race['date']);
    if(ppsStoredExpiry($vote)&&($race['monthOnly']??false)){
        $start=substr($race['date'],0,7).'-01';
        $end=(new DateTimeImmutable($start))->modify('last day of this month')->format('Y-m-d');
        $status=ppsStatus($vote,$start)===ppsStatus($vote,$end)?ppsStatus($vote,$start):'uncertain';
    }
    $result=['ppsStatus'=>$status];
    if($isReferent&&!$isMe&&!empty($vote['share_number'])&&$status==='valid') $result['ppsNumber']=$vote['number'];
    return $result;
}
