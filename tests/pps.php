<?php
require __DIR__.'/../site/api/pps.php';
function check($actual,$expected){if($actual!==$expected){fwrite(STDERR,"PPS test failed: ".json_encode([$actual,$expected])."\n");exit(1);}}
$p=['number'=>'TEST-PPS','issued_on'=>'2026-03-21','share_number'=>1,'choice'=>'yes'];
check(ppsExpiry('2026-03-21'),'2027-03-21');
check(ppsExpiry('2028-02-29'),'2029-02-28');
check(ppsStatus(null,'2027-03-21'),'missing');
check(ppsStatus($p,'2026-03-20'),'before');
check(ppsStatus($p,'2027-03-20'),'valid');
check(ppsStatus($p,'2027-03-21'),'expired');
check(ppsProfile($p,'2027-03-20')['daysLeft'],1);
$r=['date'=>'2027-03-20'];
check(ppsVoteInfo($p,$r,false,false),[]);
check(ppsVoteInfo($p,$r,true,false),['ppsStatus'=>'valid']);
check(ppsVoteInfo($p,$r,false,true),['ppsStatus'=>'valid','ppsNumber'=>'TEST-PPS']);
check(ppsVoteInfo(array_replace($p,['share_number'=>0]),$r,false,true),['ppsStatus'=>'valid']);
check(ppsVoteInfo(array_replace($p,['choice'=>'maybe']),$r,false,true),[]);
check(ppsVoteInfo($p,['date'=>'2027-03-01','monthOnly'=>true],false,true),['ppsStatus'=>'uncertain']);
check(ppsVoteInfo($p,['date'=>'2027-03-21'],false,true),['ppsStatus'=>'expired']);
$official=['number'=>'TEST-PPS','issued_on'=>null,'expires_on'=>'2027-02-11','share_number'=>1,'choice'=>'yes'];
check(ppsProfile($official,'2026-12-28')['expiresOn'],'2027-02-11');
check(ppsProfile($official,'2026-12-28')['issuedOn'],null);
check(ppsStatus($official,'2027-02-10'),'valid');
check(ppsStatus($official,'2027-02-11'),'expired');
check(ppsVoteInfo($official,['date'=>'2027-02-01','monthOnly'=>true],false,true),['ppsStatus'=>'uncertain']);
check(ppsVoteInfo($official,['date'=>'2027-02-10'],false,true),['ppsStatus'=>'valid','ppsNumber'=>'TEST-PPS']);
check(ppsStoredExpiry(array_replace($p,['expires_on'=>'2027-03-19'])),'2027-03-19');
echo "OK : validité PPS, échéances et accès au numéro.\n";
