<?php
declare(strict_types=1);
require_once __DIR__.'/pps.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ini_set('display_errors', '0');
function reply(array $data, int $code = 200): never { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function reject(string $message, int $status=400): never { reply(['error'=>$message], $status); }
function textField(array $data,string $key,int $max,bool $required=false): string {
    $v=$data[$key]??''; if (!is_string($v)) reject('Champ invalide.'); $v=trim($v);
    if (strlen($v)>$max || ($required && $v==='')) reject('Champ manquant ou trop long : '.$key); return $v;
}
function validDate(string $s): bool { return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s) && checkdate((int)substr($s,5,2),(int)substr($s,8,2),(int)substr($s,0,4)); }
function linkField(array $data,string $key): string { $s=textField($data,$key,2048); if ($s!=='' && (!filter_var($s,FILTER_VALIDATE_URL)||parse_url($s,PHP_URL_SCHEME)!=='https')) reject('Lien HTTPS invalide.'); return $s; }
function memberEmail(array $d): string { $v=strtolower(textField($d,'email',254,true)); if(!filter_var($v,FILTER_VALIDATE_EMAIL)||!str_ends_with($v,'@elloha.com')) reject('Utilise ton adresse professionnelle @elloha.com.'); return $v; }
function passwordField(array $d): string { $v=$d['password']??null; if(!is_string($v)||strlen($v)<12||strlen($v)>72) reject('Choisis un mot de passe de 12 à 72 octets.'); return $v; }
function run(PDO $db,string $sql,array $args=[]): PDOStatement { $q=$db->prepare($sql); $q->execute($args); return $q; }
function requireMember(?array $me): array { if(!$me) reject('Connecte-toi pour effectuer cette action.',401); return $me; }
function requireAdmin(?array $me): void { if(!isset($me['role'])||$me['role']!=='admin') reject('Action réservée à l’administrateur.',403); }
function rateLimit(PDO $db, string $key, int $max=10): void {
    $bucket=hash('sha256',$key.'|'.($_SERVER['REMOTE_ADDR']??'unknown')); $period=intdiv(time(),900);
    run($db,'INSERT INTO er_limits (bucket,period,hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits=hits+1',[$bucket,$period]);
    if((int)run($db,'SELECT hits FROM er_limits WHERE bucket=? AND period=?',[$bucket,$period])->fetchColumn()>$max) reject('Trop de tentatives. Réessaie dans 15 minutes.',429);
    if(random_int(1,100)===1) run($db,'DELETE FROM er_limits WHERE period<?',[$period-4]);
}
function signedIn(int $id): void { session_regenerate_id(true); $_SESSION=['uid'=>$id,'csrf'=>bin2hex(random_bytes(32))]; }
function raceFormats(array $r): array { return array_values(array_filter(array_map('trim',str_contains($r['formats'],' / ')?explode(' / ',$r['formats']):preg_split('/(?<=km)\s*,\s*|;\s*/i',$r['formats'])))); }
$diagnosticStage='CONFIG';
try {
    // Configuration jamais dans le dossier servi par le web ni dans Git.
    $file=dirname(__DIR__,3).'/.elloha-running-private/config.json';
    if(!is_readable($file)) reject('La configuration de la base n’est pas encore disponible.',503);
    $config=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    if (empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS'])==='off') reject('Connexion HTTPS obligatoire.',403);
    $diagnosticStage='DB_CONNECT';
    $db=new PDO('mysql:host='.$config['host'].';port=3306;dbname='.$config['name'].';charset=utf8mb4',$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $schema=file_get_contents(__DIR__.'/schema.sql');
    if($schema===false) throw new RuntimeException('Schema unavailable');
    foreach (explode(";\n",$schema) as $step=>$sql) if(trim($sql)!==''){
        $diagnosticStage='SCHEMA_'.($step+1); $db->exec($sql);
    }
    // Migration non destructive de la première version PPS, déjà déployée.
    $diagnosticStage='PPS_SCHEMA';
    if(!$db->query("SHOW COLUMNS FROM er_pps LIKE 'expires_on'")->fetch()){
        try{$db->exec('ALTER TABLE er_pps ADD COLUMN expires_on DATE NULL AFTER issued_on');}
        catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1060)throw $e;}
    }
    $issuedColumn=$db->query("SHOW COLUMNS FROM er_pps LIKE 'issued_on'")->fetch();
    if(($issuedColumn['Null']??'')==='NO')$db->exec('ALTER TABLE er_pps MODIFY COLUMN issued_on DATE NULL');
    $diagnosticStage='SESSION';
    session_name('ELLOHARUN'); session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']); ini_set('session.use_strict_mode','1'); if(!session_start()) throw new RuntimeException('Session unavailable');
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    $me=isset($_SESSION['uid'])?run($db,'SELECT id,name,email,role FROM er_users WHERE id=? AND active=1',[$_SESSION['uid']])->fetch():false; $me=$me?:null;
    $diagnosticStage='AUTH';
    $action=$_GET['action']??'state';
    if (!is_string($action)) reject('Action inconnue.',404);
    $body=[];
    if($action==='state'){ if($_SERVER['REQUEST_METHOD']!=='GET') reject('Méthode interdite.',405); }
    else {
        if($_SERVER['REQUEST_METHOD']!=='POST') reject('Méthode interdite.',405);
        if(!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??'')) reject('Session expirée : actualise la page.',403);
        if((int)($_SERVER['CONTENT_LENGTH']??0)>32768) reject('Requête trop grande.',413);
        $body=json_decode(file_get_contents('php://input',false,null,0,32769),true); if(!is_array($body)) reject('Requête invalide.');
    }
    if($action==='setup'){
        rateLimit($db,'setup',5); $token=textField($body,'token',200,true);
        if(empty($config['setup_token_hash'])||!hash_equals($config['setup_token_hash'],hash('sha256',$token))) reject('Code de configuration incorrect.',403);
        $email=memberEmail($body); $name=textField($body,'name',100,true); $password=passwordField($body);
        $db->beginTransaction(); $locked=run($db,"SELECT value FROM er_settings WHERE name='setup' FOR UPDATE")->fetchColumn();
        if($locked==='done'){ $db->rollBack(); reject('Le club est déjà configuré.',409); }
        run($db,'INSERT INTO er_users(email,name,password_hash,role) VALUES (?,?,?,\'admin\')',[$email,$name,password_hash($password,PASSWORD_DEFAULT)]); $id=(int)$db->lastInsertId();
        run($db,"UPDATE er_settings SET value='done' WHERE name='setup'"); $db->commit(); signedIn($id); reply(['ok'=>true]);
    }
    if($action==='login'){
        rateLimit($db,'login',15); $email=memberEmail($body); $password=$body['password']??'';
        if(!is_string($password)||strlen($password)>72) reject('Identifiants incorrects.',401);
        $u=run($db,'SELECT id,password_hash FROM er_users WHERE email=? AND active=1',[$email])->fetch();
        if(!$u||!password_verify($password,$u['password_hash'])) reject('Identifiants incorrects.',401);
        signedIn((int)$u['id']); reply(['ok'=>true]);
    }
    if($action==='logout'){ $_SESSION=[]; session_regenerate_id(true); reply(['ok'=>true]); }
    if($action==='invite'){
        requireAdmin($me); $email=memberEmail($body); $name=textField($body,'name',100,true);
        if(run($db,'SELECT id FROM er_users WHERE email=?',[$email])->fetch()) reject('Ce membre possède déjà un compte.',409);
        $token=bin2hex(random_bytes(24)); run($db,'INSERT INTO er_invites(email,name,token_hash,expires_at) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 7 DAY)) ON DUPLICATE KEY UPDATE name=VALUES(name),token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)',[$email,$name,hash('sha256',$token)]);
        reply(['ok'=>true,'token'=>$token]);
    }
    if($action==='join'){
        rateLimit($db,'join'); $email=memberEmail($body); $token=textField($body,'token',200,true); $password=passwordField($body);
        $db->beginTransaction(); $i=run($db,'SELECT name,token_hash FROM er_invites WHERE email=? AND expires_at>NOW() FOR UPDATE',[$email])->fetch();
        if(!$i||!hash_equals($i['token_hash'],hash('sha256',$token))){$db->rollBack();reject('Invitation incorrecte ou expirée.',403);}
        run($db,'INSERT INTO er_users (email,name,password_hash) VALUES (?,?,?)',[$email,$i['name'],password_hash($password,PASSWORD_DEFAULT)]);$id=(int)$db->lastInsertId();run($db,'DELETE FROM er_invites WHERE email=?',[$email]);$db->commit();signedIn($id);reply(['ok'=>true]);
    }
    $diagnosticStage='CATALOG';
    $base=json_decode(file_get_contents(__DIR__.'/catalog.json'),true,512,JSON_THROW_ON_ERROR); $races=[];
    foreach($base as $r) $races[$r['id']]=$r;
    foreach(run($db,'SELECT id,payload FROM er_races') as $row){$r=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);$r['id']=$row['id'];$races[$r['id']]=$r;}
    if($action==='state'){
        $diagnosticStage='STATE';
        $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $profile=$me?ppsProfile(run($db,'SELECT pps_number AS `number`,issued_on,expires_on,share_number FROM er_pps WHERE user_id=?',[$me['id']])->fetch()?:null,$today):null;
        foreach($races as &$r){$r['votes']=[];$r['coord']=null;$r['intentCount']=0;$r['engagedCount']=0;$r['registeredCount']=0;$r['approved']=false;}unset($r);
        foreach(run($db,'SELECT v.race_id,COUNT(*) n FROM er_votes v JOIN er_users u ON u.id=v.user_id WHERE v.choice=\'yes\' AND u.active=1 GROUP BY v.race_id') as $v) if(isset($races[$v['race_id']]))$races[$v['race_id']]['intentCount']=$races[$v['race_id']]['engagedCount']=(int)$v['n'];
        foreach(run($db,'SELECT race_id FROM er_approvals') as $a) if(isset($races[$a['race_id']]))$races[$a['race_id']]['approved']=true;
        foreach(run($db,'SELECT g.race_id,COUNT(*) n FROM er_registrations g JOIN er_users u ON u.id=g.user_id WHERE u.active=1 GROUP BY g.race_id') as $g) if(isset($races[$g['race_id']]))$races[$g['race_id']]['registeredCount']=(int)$g['n'];
        if($me){
            foreach(run($db,'SELECT v.*,u.name,p.pps_number AS `number`,p.issued_on,p.expires_on,p.share_number,c.user_id referent_id,g.user_id registered_uid FROM er_votes v JOIN er_users u ON u.id=v.user_id LEFT JOIN er_pps p ON p.user_id=v.user_id LEFT JOIN er_coord c ON c.race_id=v.race_id LEFT JOIN er_registrations g ON g.race_id=v.race_id AND g.user_id=v.user_id WHERE u.active=1') as $v) if(isset($races[$v['race_id']])){
                $isMe=(int)$v['user_id']===(int)$me['id']; $isReferent=(int)$v['referent_id']===(int)$me['id'];
                $vote=['name'=>$v['name'],'mine'=>$isMe,'choice'=>$v['choice'],'distance'=>$v['distance'],'registered'=>$v['registered_uid']!==null&&$races[$v['race_id']]['approved']];
                if($isReferent||$me['role']==='admin')$vote['registrationId']=(int)$v['user_id'];
                $vote+=ppsVoteInfo($v,$races[$v['race_id']],$isMe,$isReferent);
                $races[$v['race_id']]['votes'][]=$vote;
            }
        }
        foreach(run($db,'SELECT c.*,u.name FROM er_coord c JOIN er_users u ON u.id=c.user_id') as $c) if(isset($races[$c['race_id']]))$races[$c['race_id']]['coord']=['name'=>$me?$c['name']:'Référent désigné','mine'=>$me&&(int)$c['user_id']===(int)$me['id'],'stage'=>$c['stage'],'deadline'=>$me?($c['deadline']??''):'','logistics'=>$me?$c['logistics']:''];
        foreach(run($db,'SELECT race_id,url FROM er_posters') as $p) if(isset($races[$p['race_id']])){ $r=&$races[$p['race_id']];$r['posterAlternates']=array_values(array_unique(array_filter(array_merge([$r['poster']??''],$r['posterAlternates']??[]))));$r['poster']=$p['url'];$r['posterOverride']=true;$r['posterEditionUnknown']=true;$r['posterSource']=$p['url'];$r['photo']=false;unset($r); }
        reply(['races'=>array_values($races),'me'=>$me?['name'=>$me['name'],'role'=>$me['role'],'pps'=>$profile]:['name'=>'Visiteur'],'authenticated'=>(bool)$me,'csrf'=>$_SESSION['csrf'],'setup'=>(run($db,"SELECT value FROM er_settings WHERE name='setup'")->fetchColumn()!=='done')&&!empty($config['setup_token_hash'])]);
    }
    $diagnosticStage='WRITE';
    $me=requireMember($me); $uid=(int)$me['id'];
    if($action==='pps'){
        if(($body['remove']??false)===true){run($db,'DELETE FROM er_pps WHERE user_id=?',[$uid]);reply(['ok'=>true]);}
        $number=textField($body,'number',80,true); $issued=textField($body,'issuedOn',10); $expiry=textField($body,'expiresOn',10);
        $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        if($issued!==''&&(!validDate($issued)||$issued<'2026-01-15'||$issued>$today))reject('Date de délivrance invalide.');
        if($expiry===''&&$issued!=='')$expiry=ppsExpiry($issued); // Compatibilité avec l’ancien formulaire.
        if(!validDate($expiry)||$expiry<'2026-01-15'||$expiry>ppsExpiry($today)||($issued!==''&&$expiry<=$issued))reject('Renseigne la date « Expire le » inscrite sur ton Pass PPS.');
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{0,79}$/D',$number))reject('Numéro de PPS invalide.');
        $share=($body['shareNumber']??false)===true?1:0;
        run($db,'INSERT INTO er_pps(user_id,pps_number,issued_on,expires_on,share_number) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE pps_number=VALUES(pps_number),issued_on=VALUES(issued_on),expires_on=VALUES(expires_on),share_number=VALUES(share_number)',[$uid,$number,$issued?:null,$expiry,$share]);
        reply(['ok'=>true]);
    }
    if($action==='race'){
        $r=['id'=>bin2hex(random_bytes(16)),'title'=>textField($body,'title',100,true),'city'=>textField($body,'city',80,true),'date'=>textField($body,'date',10,true),'type'=>textField($body,'type',10,true),'formats'=>textField($body,'formats',200,true),'price'=>textField($body,'price',80),'source'=>linkField($body,'source'),'poster'=>linkField($body,'poster'),'description'=>textField($body,'description',3000),'verified'=>false];
        $deadline=textField($body,'deadline',10);if(!validDate($r['date'])||!in_array($r['type'],['Route','Trail','Autre'],true)||($deadline!==''&&(!validDate($deadline)||$deadline>$r['date'])))reject('Date ou type invalide.');
        $db->beginTransaction();run($db,'INSERT INTO er_races(id,payload) VALUES (?,?)',[$r['id'],json_encode($r,JSON_UNESCAPED_UNICODE)]);run($db,'INSERT INTO er_coord(race_id,user_id,deadline) VALUES (?,?,?)',[$r['id'],$uid,$deadline?:null]);$db->commit();reply(['ok'=>true,'id'=>$r['id']]);
    }
    $id=textField($body,'id',100,true); if(!isset($races[$id]))reject('Course inconnue du calendrier partagé.',404);$race=$races[$id];
    // Verrou commun par course : le seuil et l’envoi ne peuvent pas se contredire en cas de requêtes simultanées.
    $db->beginTransaction();run($db,'INSERT IGNORE INTO er_race_locks(race_id) VALUES (?)',[$id]);run($db,'SELECT race_id FROM er_race_locks WHERE race_id=? FOR UPDATE',[$id]);$coord=run($db,'SELECT * FROM er_coord WHERE race_id=?',[$id])->fetch();
    $approved=(bool)run($db,'SELECT race_id FROM er_approvals WHERE race_id=?',[$id])->fetchColumn();
    if($action==='vote'){
        if($approved||($coord['stage']??'')==='sent')reject('Liste déjà transmise ou validée. Contacte le référent.',409);
        $choice=textField($body,'choice',10,true);$distance=textField($body,'distance',80);
        if(!in_array($choice,['yes','maybe','no','none'],true)||($choice==='yes'&&!in_array($distance,raceFormats($race),true)))reject('Choix ou distance invalide.');
        if($choice==='none')run($db,'DELETE FROM er_votes WHERE race_id=? AND user_id=?',[$id,$uid]);else run($db,'INSERT INTO er_votes (race_id,user_id,choice,distance) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE choice=VALUES(choice),distance=VALUES(distance)',[$id,$uid,$choice,$choice==='yes'?$distance:'']);
    }elseif($action==='coordination'){
        if(($body['action']??'')==='claim'){
            if($coord&&(int)$coord['user_id']!==$uid)reject('Un référent est déjà désigné.',409);
            if(!$coord)run($db,'INSERT INTO er_coord(race_id,user_id) VALUES (?,?)',[$id,$uid]);
        }else{
            if(!$coord||(int)$coord['user_id']!==$uid)reject('Action réservée au référent.',403);
            $deadline=textField($body,'deadline',10);$stage=textField($body,'stage',10,true);$logistics=textField($body,'logistics',3000);
            if(($deadline!==''&&(!validDate($deadline)||!($race['monthOnly']??false)&&$deadline>$race['date']))||!in_array($stage,['open','sent'],true))reject('Organisation invalide.');
            if($approved&&$stage!=='sent')reject('La course est validée : l’administrateur doit d’abord retirer cette validation.',409);
            if($stage==='sent'&&!$approved&&(int)run($db,"SELECT COUNT(*) FROM er_votes v JOIN er_users u ON u.id=v.user_id WHERE v.race_id=? AND v.choice='yes' AND u.active=1",[$id])->fetchColumn()<5)reject('Il faut cinq intentions fermes.',409);
            run($db,'UPDATE er_coord SET deadline=?,logistics=?,stage=? WHERE race_id=?',[$deadline?:null,$logistics,$stage,$id]);
        }
    }elseif($action==='approval'){
        requireAdmin($me);
        $approve=$body['approved']??null;if(!is_bool($approve))reject('Validation invalide.');
        if($approve){
            if(($coord['stage']??'')!=='sent')reject('Le référent doit d’abord transmettre la liste.',409);
            if((int)run($db,"SELECT COUNT(*) FROM er_votes v JOIN er_users u ON u.id=v.user_id WHERE v.race_id=? AND v.choice='yes' AND u.active=1",[$id])->fetchColumn()<5)reject('Il faut cinq intentions fermes.',409);
            run($db,'INSERT IGNORE INTO er_approvals(race_id,approved_by) VALUES (?,?)',[$id,$uid]);
        }else{
            if(run($db,'SELECT user_id FROM er_registrations WHERE race_id=? LIMIT 1',[$id])->fetchColumn())reject('Retire d’abord les confirmations d’inscription concernées.',409);
            run($db,'DELETE FROM er_approvals WHERE race_id=?',[$id]);
        }
    }elseif($action==='registration'){
        if($me['role']!=='admin'&&(!$coord||(int)$coord['user_id']!==$uid))reject('Action réservée au référent ou à l’administrateur.',403);
        if(!$approved)reject('La validation de la direction doit être enregistrée avant les inscriptions.',409);
        $target=$body['userId']??null;$registered=$body['registered']??null;
        if(!is_int($target)||$target<1||!is_bool($registered))reject('Confirmation invalide.');
        if($registered){
            if(!run($db,"SELECT v.user_id FROM er_votes v JOIN er_users u ON u.id=v.user_id WHERE v.race_id=? AND v.user_id=? AND v.choice='yes' AND u.active=1",[$id,$target])->fetchColumn())reject('Ce coureur n’a pas confirmé son intention.',409);
            run($db,'INSERT IGNORE INTO er_registrations(race_id,user_id,confirmed_by) VALUES (?,?,?)',[$id,$target,$uid]);
        }else run($db,'DELETE FROM er_registrations WHERE race_id=? AND user_id=?',[$id,$target]);
    }elseif($action==='poster'){
        if($me['role']!=='admin'&&(!$coord||(int)$coord['user_id']!==$uid))reject('Action réservée au référent ou à l’administrateur.',403);
        $url=linkField($body,'url');if(!$url)reject('Lien requis.');run($db,'INSERT INTO er_posters(race_id,url) VALUES (?,?) ON DUPLICATE KEY UPDATE url=VALUES(url)',[$id,$url]);
    }else reject('Action inconnue.',404);
    $db->commit();reply(['ok'=>true]);
}catch(Throwable $e){
    if(isset($db)&&$db->inTransaction())$db->rollBack();
    $driverCode=$e instanceof PDOException ? ($e->errorInfo[1]??null) : null;
    $code='ER_'.$diagnosticStage.'_'.(is_numeric($driverCode)?(int)$driverCode:'ERROR');
    error_log('elloha-running API: '.$code.' / '.get_class($e).' / '.$e->getCode());
    // Aucun identifiant, mot de passe, DSN, chemin ni détail SQL dans le retour public.
    $message=match($diagnosticStage){
        'DB_CONNECT'=>'Connexion à la base indisponible.',
        'SESSION'=>'Session du club indisponible.',
        default=>'Service du club temporairement indisponible.'
    };
    reply(['error'=>$message.' ('.$code.')','diagnostic'=>$code],503);
}

