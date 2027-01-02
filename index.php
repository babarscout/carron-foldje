<?php
// ================================================================
// CARRON FÖLDJE – FŐ PROGRAMFÁJL
// Ez a fájl tartalmazza a PHP-adatbázis műveleteket, a HTML-felületet,
// a CSS-megjelenést és a JavaScript játékmeneti funkciókat.
// A könnyebb szerkesztéshez a fontos részek előtt magyar megjegyzések vannak.
// ================================================================
declare(strict_types=1);
require __DIR__ . '/auth/lib/session.php';
auth_start_session();
auth_headers();
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
require __DIR__ . '/auth/lib/db.php';
require_once __DIR__ . '/auth/lib/game-database.php';
require_once __DIR__ . '/auth/lib/game-access.php';
require_once __DIR__ . '/auth/lib/game-rules.php';
require_once __DIR__ . '/auth/lib/game-missions.php';
require_once __DIR__ . '/auth/lib/game-economy.php';
require_once __DIR__ . '/auth/lib/game-migrations.php';

$apiRequest = isset($_GET['api']);
if (game_request_has_untrusted_game_key()) {
    http_response_code(400);
    if ($apiRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'A játékadatbázis-azonosító nem adható meg a kérésben.'], JSON_UNESCAPED_UNICODE);
    } else {
        ?><!doctype html><html lang="hu"><meta charset="utf-8"><title>Érvénytelen kérés</title><body><main><h1>Érvénytelen kérés</h1><p>A játékadatbázist a fiók határozza meg.</p></main></body></html><?php
    }
    exit;
}
try {
    $accounts = auth_db();
    auth_refresh_identity($accounts);
    $pdo = game_open_for_authenticated_user($accounts);
} catch (GameAccessError $error) {
    http_response_code($error->httpStatus);
    if ($apiRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
    } elseif ($error->httpStatus === 401) {
        header('Location: auth/index.php?view=login');
    } else {
        ?><!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>A játék nem érhető el</title><body><main><h1>A játék nem érhető el</h1><p><?= htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></main></body></html><?php
    }
    exit;
} catch (Throwable $error) {
    error_log('[CarronGame] A játékkapcsolat előkészítése sikertelen (' . get_class($error) . ').');
    http_response_code(503);
    if ($apiRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'A játék jelenleg nem érhető el.'], JSON_UNESCAPED_UNICODE);
    } else {
        ?><!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>A játék nem érhető el</title><body><main><h1>A játék jelenleg nem érhető el</h1><p>Próbáld meg később.</p></main></body></html><?php
    }
    exit;
}
function out($x,int $c=200):never{http_response_code($c);header('Content-Type: application/json; charset=utf-8');echo json_encode($x,JSON_UNESCAPED_UNICODE);exit;}
/** Egy játékművelet: minden változás egy tranzakcióban történik, hiba esetén semmi sem módosul. */
function act(PDO $pdo,callable $work):never{
 $pdo->beginTransaction();
 try{$result=$work();$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 out(['ok'=>true]+(is_array($result)?$result:['message'=>(string)$result]));
}
function row(PDO $pdo,string $sql,array $args=[]):array|false{$q=$pdo->prepare($sql);$q->execute($args);return $q->fetch(PDO::FETCH_ASSOC);}
function val(PDO $pdo,string $sql,array $args=[]):mixed{$q=$pdo->prepare($sql);$q->execute($args);return $q->fetchColumn();}
function run(PDO $pdo,string $sql,array $args=[]):int{$q=$pdo->prepare($sql);$q->execute($args);return $q->rowCount();}
function post_int(string $k,int $default=0):int{return (int)($_POST[$k]??$default);}
function post_text(string $k,string $default=''):string{$v=$_POST[$k]??$default;return is_string($v)?trim($v):$default;}
function later(string $time,int $hours):string{return (new DateTimeImmutable($time,new DateTimeZone('UTC')))->modify('+'.$hours.' hours')->format('Y-m-d H:i:s');}

/** Egy teljes, legalább négyfős, itthon lévő szakasz katonái. */
function ready_squad(PDO $pdo,int $squad):array{
 if($squad===0)throw new Exception(GARRISON_STAYS);if(!val($pdo,'SELECT 1 FROM squad_names WHERE squad=?',[$squad]))throw new Exception('A szakasz nem található.');
 // A sebesült, tanuló vagy beosztásban lévő katona itthon marad; az úton lévő szakasz viszont nem küldhető el újra.
 $q=$pdo->prepare('SELECT s.id,m.mission_type busy FROM soldiers s LEFT JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.squad=? ORDER BY s.id');$q->execute([$squad]);$all=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($all as $s)if(in_array($s['busy'],GAME_ROAD_MISSIONS,true))throw new Exception('A szakasz már úton van.');
 $fit=array_filter($all,static fn(array $s):bool=>$s['busy']===null);if(count($fit)<4)throw new Exception('Legalább négy bevethető katona kell a szakaszban.');
 return array_map('intval',array_column($fit,'id'));
}
const GARRISON_STAYS='A Helyőrség nem szakasz: az emberei itthon maradnak, és a palánkot védik. Akit útnak indítanál, tedd előbb egy szakaszba.';
/** Itthon lévő katona, aki a falakon kívülre is küldhető: a Helyőrség emberei nem. */
function soldier_for_road(PDO $pdo,int $id):array{$s=soldier_at_home($pdo,$id);if((int)$s['squad']===0)throw new Exception($s['name'].' a Helyőrség tagja. '.GARRISON_STAYS);return $s;}
function soldier_at_home(PDO $pdo,int $id):array{
 $s=row($pdo,'SELECT s.*,m.mission_type busy FROM soldiers s LEFT JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.id=?',[$id]);
 if(!$s)throw new Exception('A katona nem található.');if($s['busy'])throw new Exception($s['name'].(['hospital'=>' a kórházban gyógyul.','training'=>' kiképzésen van.','recruit_training'=>' újoncot képez.','post'=>' szolgálatban van.','work'=>' éppen dolgozik.','aid'=>' egy szomszéd helyőrségben szolgál.'][$s['busy']]??' éppen úton van.'));return $s;
}
function ready_horse(PDO $pdo,int $id):?int{
 if($id<1)return null;
 $h=row($pdo,'SELECT * FROM horses WHERE id=? AND soldier_id IS NULL AND id NOT IN ('.GAME_BUSY_HORSES.')',[$id]);
 if(!$h)throw new Exception('Ez a ló úton van, vagy már van gazdája.');if((int)$h['condition']<GAME_HORSE_MIN_CONDITION)throw new Exception($h['name'].' kimerült, előbb pihennie kell az istállóban.');return (int)$h['id'];
}
/** Az útra kelő lovak: a lovasok sajátja magától megy, mellé annyi málhás ló fér, hogy két katonára egy jusson. @param int[] $ids @return int[] */
function trip_horses(PDO $pdo,array $ids):array{
 $own=game_own_horses($pdo,$ids);$more=post_ids('horses');$room=max(0,game_horse_limit(count($ids))-count($own));
 if(count($more)>$room)throw new Exception($own?'A lovasok saját lova mellé legfeljebb '.$room.' málhás ló mehet.':'Két katonára legfeljebb egy ló jut: ezzel az egységgel '.$room.' ló mehet.');
 foreach($more as $h)ready_horse($pdo,$h);return [...$own,...$more];
}
/** A böngészőből vesszővel elválasztva érkező azonosítók. @return int[] */
function post_ids(string $k):array{return array_values(array_unique(array_filter(array_map('intval',explode(',',post_text($k))),static fn(int $i):bool=>$i>0)));}
/** Ismert terepű hexa, ahol nem dolgozik senki. */
function work_hex(PDO $pdo,string $terrain):array{
 $h=row($pdo,'SELECT q,r FROM map_hexes WHERE q=? AND r=? AND terrain=? AND discovered=1 AND is_home=0',[post_int('q',-999),post_int('r',-999),$terrain]);if(!$h)throw new Exception($terrain==='plains'?'Itt nincs megművelhető föld.':($terrain==='mountain'?'Itt nincs felfedezett hegy.':'Itt nincs felfedezett erdő.'));
 if(val($pdo,'SELECT 1 FROM work_crews WHERE q=? AND r=?',[$h['q'],$h['r']]))throw new Exception('Itt már dolgozik egy csapat.');if(($c=game_camp($pdo))&&$c['q']===(int)$h['q']&&$c['r']===(int)$h['r'])throw new Exception('Itt a betörők tábora áll. Előbb verjétek szét.');
 $home=row($pdo,'SELECT q,r FROM map_hexes WHERE is_home=1');return [(int)$h['q'],(int)$h['r'],game_hex_distance((int)$home['q'],(int)$home['r'],(int)$h['q'],(int)$h['r'])];
}
/** Egy CSP a munkára. Ha még nincs kész, csak a haladást menti; a kész munkát a hívó végzi el. */
function pay_step(PDO $pdo,string $job,int $cost):?array{return game_pay_step($pdo,$job,$cost)?null:['progress'=>true,'message'=>''];}
/** Admin módban ezek a műveletek sem CSP-be, sem pénzbe, sem alapanyagba nem kerülnek. A felületen ugyanezt a freeJob dönti el. */
const FREE_ACTIONS=['start_style','upgrade_building','build_palisade','build_work','build_rack','craft','forge','forge_new','train_soldier','start_training','start_recruit_training','study','draft','talent_learn','doctrine_learn','design_save','depot_build','decree','spy_send','spy_plot'];
function active_journey(PDO $pdo):array{$j=row($pdo,'SELECT * FROM journey WHERE id=1');if($j['status']!=='active')throw new Exception('Nincs folyamatban lévő felderítőút.');return $j;}
/** A lejátszott csatát lezárja, és jelentést ad. */
function fight_go(PDO $pdo,array $f):array{
 $report=game_fight_settle($pdo,$f,game_simulated_time($pdo));
 // Sikertelen roham után az ellenség sebzetten marad: újra támadható, kikerülhető, vagy haza lehet menni.
 if($report['journey_over']||val($pdo,'SELECT status FROM journey WHERE id=1')!=='active')game_finish_journey($pdo);
 return ['report'=>$report,'message'=>''];
}
function has_animals(PDO $pdo):bool{return (bool)val($pdo,"SELECT 1 FROM forest_encounters WHERE status='active' LIMIT 1");}
function require_admin_mode():void{if(!auth_is_admin()||!auth_admin_mode())out(['error'=>'Ez a művelet csak admin módban engedélyezett.'],403);}

// [PHP API – JÁTÉKMŰVELETEK] A böngésző innen kéri le és menti a játék adatait.
// A számok (árak, jutalmak, menetidők) az auth/lib/game-rules.php fájlban vannak.
if(isset($_GET['api'])){
 $a=$_POST['action']??$_GET['action']??'';
 try{
  $method=$_SERVER['REQUEST_METHOD']??'GET';
  if($a==='state'){if($method!=='GET')out(['error'=>'Ehhez a művelethez GET szükséges.'],405);}
  else{if($method!=='POST')out(['error'=>'Az írási művelethez POST szükséges.'],405);auth_check_csrf();}
  if($a==='set_admin_mode'){
   if(!auth_is_admin())out(['error'=>'Ehhez a művelethez adminjogosultság szükséges.'],403);
   $enabled=$_POST['enabled']??'';if(!in_array($enabled,['0','1'],true))out(['error'=>'Érvénytelen adminnézet.'],400);
   $_SESSION['admin_mode']=$enabled==='1';out(['ok'=>true,'admin_mode'=>auth_admin_mode()]);
  }
  if($a==='set_player_role'){
   if(!auth_is_owner()||!auth_admin_mode())out(['error'=>'Adminjogot csak a tulajdonos adhat, admin módban.'],403);
   $to=$_POST['admin']??'';if(!in_array($to,['0','1'],true))out(['error'=>'Érvénytelen jogosultság.'],400);
   out(['ok'=>true,'message'=>auth_set_role($accounts,post_int('user_id'),$to==='1')]);
  }
  if(in_array($a,['save_animal','dev_add_csp','dev_time','dev_advance_day','dev_reset_game','dev_unlock_all','dev_add_soldier','dev_xp','dev_raid','barb_trial','relation_change','map_edit'],true)&&!auth_is_admin())out(['error'=>'Ehhez a művelethez adminjogosultság szükséges.'],403);
  if(in_array($a,['save_commander','save_relic'],true))require_admin_mode();
  // A tárgyadatok minden játékosnál érvényesek, ezért csak a tulajdonos írhatja át őket.
  if(in_array($a,['save_item_sheet','save_barbarian'],true)&&(!auth_is_owner()||!auth_admin_mode()))out(['error'=>'A tárgyak és a barbárok adatait csak a tulajdonos írhatja át, admin módban.'],403);
  game_army_init($pdo);game_sync_clock($pdo);game_unlocks_refresh($pdo);game_quests_watch($pdo);
  // Admin módban minden épület azonnal és ingyen fejleszthető, a palánk is.
  game_free_work(auth_admin_mode()&&in_array($a,FREE_ACTIONS,true));
  if(isset(GAME_LOCKED_ACTIONS[$a])&&!(in_array($a,['build_palisade','build_work'],true)&&auth_admin_mode()))game_require_open($pdo,GAME_LOCKED_ACTIONS[$a]);

  // ---------------------------------------------------------------- A teljes játékállapot
  if($a==='state'){
   $all=static fn(string $sql):array=>$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
   $state=$pdo->query('SELECT k,v FROM game_state')->fetchAll(PDO::FETCH_KEY_PAIR);
   $state['soldier_capacity']=game_capacity($pdo,'barracks');$state['inventory_capacity']=game_capacity($pdo,'warehouse');
   $now=$state['sim_time'];$day=(int)$state['day_counter'];
   $state['next_payday_at']=later($state['next_day_at'],24*max(0,(int)$state['next_payday_day']-$day-1));
   $powers=game_all_powers($pdo);$worn=game_soldier_gear_totals($pdo);$state['date']=game_date_text($day);$state['quests_at']=later($state['next_day_at'],24*max(0,(int)($state['next_quest_day']??$day+1)-$day-1));$state['leader_limit']=game_leader_limit($pdo);$state['leader_count']=game_leader_count($pdo);$state['supply_need']=game_payday_need($pdo);$state['fire_need']=game_fire_need($pdo);$state['horse_places']=game_building_places($pdo,'stable');$state['horse_care']=game_horse_care($pdo);$mounts=game_mounts($pdo);$loads=game_loads($pdo);
   $missions=$all('SELECT soldier_id,mission_type,mission_ref,status,available_at FROM soldier_missions');$busy=array_map('intval',array_column($missions,'soldier_id'));
   $soldiers=$all('SELECT id,squad,name,class,combat_role,age,level,experience,unspent_points,strength,dexterity,constitution,intelligence,morale,leader,trait,friend_id,medals,scar,kills,wins FROM soldiers ORDER BY squad,id');
   $bonus=game_bonuses($pdo);foreach($soldiers as &$s){$s['horse']=$mounts[(int)$s['id']]??null;$s['unit']=game_unit_label($s['class'],$s['horse']!==null);$s['load']=$loads[(int)$s['id']];$s['power']=$powers[(int)$s['id']];$s['busy']=in_array((int)$s['id'],$busy,true);$s['gear']=$worn[(int)$s['id']]??GAME_NO_GEAR;
    $fit=$s['horse']['fit']??false;$s['hp']=game_soldier_hp($s,$fit,game_unit($s['class']==='Eques'&&!$fit?'Pedes':$s['class']),$s['gear']['hp']+($bonus['hp']??0));$s['crit']=game_soldier_crit($s,$s['gear']['crit']+($bonus['crit']??0));$s['block']=max(0,min(GAME_BLOCK_MAX,$s['gear']['block']+($s['combat_role']==='ranged'?0:$bonus['block']??0)));$s['lead']=game_leader_score($s);}unset($s);
   $atDay=static fn(int $d):string=>later($state['next_day_at'],24*max(0,$d-$day-1));
   $wounded=game_wounded($pdo);foreach($wounded as &$w)$w['heals_at']=gmdate('Y-m-d H:i:s',strtotime($now.' UTC')+(int)ceil($w['left']*60));unset($w);
   $trainings=$all('SELECT * FROM trainings ORDER BY finish_day');foreach($trainings as &$t)$t['finish_at']=$atDay((int)$t['finish_day']);unset($t);
   $lessons=$all('SELECT * FROM style_lessons ORDER BY finish_day');foreach($lessons as &$t)$t['finish_at']=$atDay((int)$t['finish_day']);unset($t);
   $quests=game_quests($pdo);foreach($quests as &$w)$w+=['next_at'=>$w['next_day']===null?null:$atDay($w['next_day']),'deadline_at'=>$w['deadline_day']===null?null:$atDay((int)$w['deadline_day'])];unset($w);
   if($urgent=game_urgent_view($pdo))$urgent['until_at']=$atDay($urgent['until']);
   $bonuses=game_item_bonuses($pdo);
   $items=$all('SELECT id,slug,name,category,image,qty FROM items ORDER BY id');
   foreach($items as &$i){$i+=['bonus'=>$bonuses[(int)$i['id']],'slots'=>game_item_slots($i['category'],$i['slug']),'wearable'=>game_soldier_can_carry($i)]+game_gear($i['slug']);}unset($i);
   $assignments=$all("SELECT ca.*,p.name province_name,s.name soldier_name,sn.name squad_name FROM campaign_assignments ca JOIN provinces p ON p.id=ca.province_id LEFT JOIN soldiers s ON s.id=ca.soldier_id LEFT JOIN squad_names sn ON sn.squad=ca.squad ORDER BY ca.id");
   foreach($assignments as &$c){
    $ch=game_campaign_horses($pdo,(int)$c['id']);$c['horses']=$ch?$pdo->query('SELECT name FROM horses WHERE id IN ('.implode(',',$ch).') ORDER BY name')->fetchAll(PDO::FETCH_COLUMN):[];
    $c['soldiers']=count(game_mission_soldiers($pdo,'campaign',(string)$c['id']));
    if($c['status']==='at_destination')$c['service_days']=game_service_days($c['arrival_at'],$now);
    $c['reward']=game_campaign_reward($pdo,$c['province_name'],$c['soldiers'],(int)$c['service_days'],count($ch),(bool)$c['commander_id'],(int)$c['ally_men']);$c['ally']=$c['ally_id']?val($pdo,'SELECT name FROM npc_garrisons WHERE relation_id=?',[$c['ally_id']]):null;
   }unset($c);
   $order=array_flip(array_keys(GAME_PROVINCES));$provinces=$all('SELECT * FROM provinces');foreach($provinces as &$v){$v['open']=game_province_open($pdo,$v['name']);$v['map']=GAME_PROVINCES[$v['name']]['map']??'';}unset($v);usort($provinces,static fn(array $x,array $y):int=>$y['open']<=>$x['open']?:($order[$x['name']]??99)<=>($order[$y['name']]??99));
   $messages=$pdo->prepare('SELECT * FROM diplomacy_messages WHERE day=?');$messages->execute(['sim-'.$day]);
   $journey=row($pdo,'SELECT * FROM journey WHERE id=1');$encounters=$all("SELECT * FROM forest_encounters WHERE status='active' ORDER BY id");
   $mapAdmin=auth_admin_mode();$merchant=game_merchant($pdo);$merchant['change_at']=$atDay((int)$merchant['change_day']);
   $requests=$all("SELECT x.*,g.name FROM requests x JOIN npc_garrisons g ON g.relation_id=x.relation_id WHERE x.status IN ('open','working') ORDER BY x.deadline_day,x.id");foreach($requests as &$x)$x['deadline_at']=$atDay((int)$x['deadline_day']);unset($x);
   $loans=game_loans($pdo);foreach($loans as &$l)$l['overdue']=$l['due_at']<=$now;unset($l);
   out([
    'state'=>$state,'rules'=>game_rules_for_client(),'soldiers'=>$soldiers,'missions'=>$missions,'items'=>$items,
    'gear'=>$all('SELECT sg.id,sg.soldier_id,sg.item_id,sg.qty,i.name,i.slug,i.image FROM soldier_gear sg JOIN items i ON i.id=sg.item_id ORDER BY sg.soldier_id,sg.id'),
    'horses'=>$all("SELECT h.*,CASE WHEN h.id IN (SELECT horse_id FROM campaign_horses) THEN 'hadjáraton' WHEN h.id IN (SELECT horse_id FROM journey_horses) THEN 'felderítésen' WHEN h.id IN (SELECT horse_id FROM recruit_training) THEN 'kiképzésen' ELSE 'szabad' END status FROM horses h ORDER BY h.id"),
    'squads'=>$all('SELECT n.squad,n.name,COUNT(s.id) soldier_count,COUNT(s.id)-COUNT(m.soldier_id) available_count,SUM(CASE WHEN m.mission_type IN '.game_road_sql().' THEN 1 ELSE 0 END) road_count,SUM(CASE WHEN m.mission_type=\'hospital\' THEN 1 ELSE 0 END) wounded_count,(SELECT soldier_id FROM squad_leaders l WHERE l.squad=n.squad) leader_id,(SELECT focus FROM squad_leaders l WHERE l.squad=n.squad) focus FROM squad_names n LEFT JOIN soldiers s ON s.squad=n.squad LEFT JOIN soldier_missions m ON m.soldier_id=s.id GROUP BY n.squad,n.name ORDER BY n.squad'),
    'buildings'=>$all('SELECT * FROM game_buildings ORDER BY unlocked DESC,building_key'),
    'journey'=>$journey,'encounters'=>$encounters,'battle'=>$encounters?game_battle_odds($pdo,game_mission_soldiers($pdo,'forest_journey','1'),$journey['place']==='mountain')+['evade_cost'=>game_squad_has($pdo,game_mission_soldiers($pdo,'forest_journey','1'),'rope')?0:1]:null,
    'commander'=>($cmd=row($pdo,'SELECT * FROM commander WHERE id=1'))+['need'=>game_commander_need((int)$cmd['level']),'total'=>game_commander_total($pdo)],'commanderTotals'=>game_commander_totals($pdo),
    'commanderEquipment'=>$all('SELECT ce.slot,ce.item_id,i.name,i.slug,i.image FROM commander_equipment ce JOIN items i ON i.id=ce.item_id'),
    'relics'=>$all('SELECT * FROM commander_relics ORDER BY slot'),'relicList'=>game_relics_view($pdo),'relicNews'=>json_decode($state['relic_news']??'[]',true),
    'provinces'=>$provinces,'assignments'=>$assignments,
    'relations'=>$all('SELECT g.relation_id id,g.name,g.commander_name,g.troop_count,g.kind,g.modern_name,g.trait,g.q,g.r,d.score,d.last_envoy_day FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE h.discovered=1 ORDER BY g.name'),
    'diplomacyMessages'=>$messages->fetchAll(PDO::FETCH_ASSOC),'loans'=>$loans,
    'recruit'=>row($pdo,'SELECT * FROM recruit_training WHERE id=1'),
    'events'=>$all('SELECT id,at,kind,message FROM game_events ORDER BY at DESC,id DESC LIMIT 25'),
    'hospital'=>game_hospital($pdo),'wounded'=>$wounded,'trainings'=>$trainings,'posts'=>$all("SELECT * FROM garrison_posts WHERE role IN ('doctor','stable_hand') ORDER BY post_key"),'grooms'=>game_specialists($pdo,'stable_hand'),'doctors'=>game_specialists($pdo,'doctor'),'scholars'=>game_specialists($pdo,'scholar'),'officerSkills'=>(object)game_officer_skills($pdo),'quests'=>$quests,'freeHospital'=>auth_admin_mode(),
    'progress'=>(object)$pdo->query('SELECT job,paid FROM work_progress')->fetchAll(PDO::FETCH_KEY_PAIR),'journeyHorses'=>array_map('intval',$pdo->query('SELECT horse_id FROM journey_horses')->fetchAll(PDO::FETCH_COLUMN)),'mapAdmin'=>$mapAdmin,'news'=>$all('SELECT * FROM news_heard ORDER BY id DESC LIMIT 30'),'season'=>game_season_info($day),'prices'=>game_prices($pdo),'merchant'=>$merchant,'raid'=>game_raid_view($pdo),'army'=>game_army_view($pdo),'realm'=>game_realm_view($pdo),'treaties'=>$all('SELECT * FROM treaties'),'plans'=>game_plans($pdo),'planLog'=>game_plan_log($pdo),'cityPlans'=>(object)game_city_view($pdo),'styles'=>(object)game_leader_styles($pdo),'styleWins'=>(object)game_style_wins($pdo),'lessons'=>$lessons,'horsePrices'=>game_horse_prices($pdo),'wage'=>game_wage($pdo,count($soldiers)),'lairFoes'=>$mapAdmin?GAME_LAIR_FOES:[],'requests'=>$requests,'veterans'=>$all('SELECT * FROM veterans ORDER BY id DESC'),'journeyEvent'=>game_journey_event($pdo),'route'=>$journey['status']==='active'||$encounters?game_route($pdo):null,'routes'=>(object)game_routes_view($pdo),'locks'=>game_locks_view($pdo),'unlockNews'=>json_decode($state['unlock_news']??'[]',true),'career'=>game_career_view($pdo,$state),'workCrews'=>$all('SELECT w.*,h.place_name,(SELECT COUNT(*) FROM soldier_missions m WHERE m.mission_type=\'work\' AND m.mission_ref=CAST(w.id AS TEXT)) men FROM work_crews w JOIN map_hexes h ON h.q=w.q AND h.r=w.r ORDER BY w.return_at'),
    'mapCells'=>$all('SELECT h.q,h.r,h.terrain,h.discovered,h.is_home,h.npc_name,h.place_name,h.site,g.commander_name,g.troop_count,g.kind,g.modern_name FROM map_hexes h LEFT JOIN npc_garrisons g ON g.q=h.q AND g.r=h.r'.($mapAdmin?'':" WHERE h.discovered=1 OR g.kind='capital'").' ORDER BY h.q,h.r'),
    'mapExpeditions'=>$all("SELECT q,r,squad,started_at,arrival_at,return_at,status FROM map_expeditions WHERE status IN ('outbound','returning') ORDER BY return_at"),
    'unlockDays'=>(object)(json_decode($state['unlock_days']??'',true)?:[]),'bonus'=>(object)$bonus,'haul'=>['wood'=>game_work_factor($pdo,'wood'),'ore'=>game_work_factor($pdo,'ore')],'research'=>game_research_view($pdo),'letters'=>game_mail_list($pdo),'talents'=>game_talents($pdo),'talentPoints'=>game_talent_points($pdo),'officers'=>(object)game_officers($pdo),'envoyCsp'=>game_envoy_csp($pdo),'neighbours'=>game_joint_view($pdo),'journeyAlly'=>game_joint_trip($pdo),'urgent'=>$urgent,'saga'=>game_saga_view($pdo),'digest'=>game_digest($pdo),'duties'=>(object)game_duties_view($pdo),'namedWeapons'=>$all('SELECT * FROM named_weapons ORDER BY id'),'mainWeapons'=>(object)game_main_weapons($pdo),'weaponWins'=>$all('SELECT * FROM weapon_wins'),
    'canEditItems'=>$mapAdmin&&auth_is_owner(),'itemNotes'=>$mapAdmin&&auth_is_owner()?(object)array_filter(array_map(static fn(array $x):string=>(string)($x['note']??''),game_items_custom())):null,
    'userId'=>(int)$_SESSION['auth_user_id'],'players'=>$mapAdmin&&auth_is_owner()?auth_players($accounts):null,'animals'=>$mapAdmin?$all('SELECT * FROM animal_types ORDER BY id'):[],'barbarians'=>$mapAdmin?game_barbarians_view():null,
   ]);
  }

  // ---------------------------------------------------------------- Épületek, raktár, kereskedő
  if($a==='upgrade_building')act($pdo,function()use($pdo){
   $key=post_text('building');if(in_array($key,['stable','smithy','research'],true)&&!auth_admin_mode())game_require_open($pdo,$key);$costs=GAME_BUILDING_COSTS[$key]??null;if(!$costs)throw new Exception('Ez az épület még nem fejleszthető.');
   $b=row($pdo,'SELECT level,unlocked,name FROM game_buildings WHERE building_key=?',[$key]);if(!$b||(int)$b['unlocked']!==1)throw new Exception('Ez az épület még nem érhető el.');
   $level=(int)$b['level'];$n=max(1,$level);
   if($level>=(GAME_BUILDING_MAX[$key]??99))throw new Exception($b['name'].': ez már a legmagasabb szint.');
   // Admin módban minden fejlesztés ingyenes és azonnali, és kutatás sem kell hozzá.
   if(auth_admin_mode())$costs=['log'=>0,'csp'=>0];else game_require_research($pdo,$key,$level+1);
   // A fa az első ütemben fogy el, a CSP egyesével.
   game_take_materials($pdo,'build:'.$key,['log'=>(int)ceil($costs['log']*$n*(1-min(50,game_bonus($pdo,'build'))/100))]);if($wait=pay_step($pdo,'build:'.$key,$costs['csp']*$n))return $wait;
   run($pdo,'UPDATE game_buildings SET level=level+1 WHERE building_key=?',[$key]);
   game_unlock_posts($pdo);if($key==='smithy'&&!game_is_open($pdo,'smithy'))game_open_locks($pdo,game_unlocked($pdo),['smithy']);if($key==='research'&&!game_is_open($pdo,'research'))game_open_locks($pdo,game_unlocked($pdo),['research']);
   if($key==='stable'&&$level===0){
    if(!game_is_open($pdo,'stable'))game_open_locks($pdo,game_unlocked($pdo),['stable']);
    $names=(int)val($pdo,'SELECT COUNT(*) FROM horses')?[game_horse_name($pdo)]:['Vihar','Fakó'];foreach($names as $n)run($pdo,'INSERT INTO horses(name,condition) VALUES(?,100)',[$n]);
    return 'Az istálló felépült. Az első lovaid: '.implode(' és ',$names).'.';
   }
   return $level===0?$b['name'].' felépült.':$b['name'].' fejlesztve: '.($level+1).'. szint.'.(($p=GAME_BUILDING_PERKS[$key][$level+1]??null)?' '.$p[0].': '.$p[1]:'');
  });
  if($a==='craft')act($pdo,function()use($pdo){
   $slug=post_text('item');$c=GAME_CRAFTS[$slug]??null;if(!$c)throw new Exception('Ilyet a műhely nem készít.');
   game_take_materials($pdo,'craft:'.$slug,$c['items']);if($wait=pay_step($pdo,'craft:'.$slug,$c['csp']))return $wait;if(!game_store_item($pdo,$slug,1))throw new Exception('A raktár megtelt.');return 'Elkészült: '.$c['name'].'.';
  });
  // A kovács a raktárban (0), a parancsnokon (-1) vagy egy katonánál lévő tárgyat fejleszt; minden gombnyomás 1 CSP.
  if($a==='forge')act($pdo,function()use($pdo){$who=post_int('who');if($who>0)soldier_at_home($pdo,$who);return game_forge($pdo,post_text('item'),$who,post_text('line'))?:['progress'=>true,'message'=>''];});
  if($a==='forge_new')act($pdo,fn()=>game_forge_new($pdo,post_text('item'))?:['progress'=>true,'message'=>'']);
  if($a==='plan_copy')act($pdo,fn()=>game_plan_copy($pdo,post_int('id'))?:['progress'=>true,'message'=>'']);
  if($a==='market_buy'||$a==='market_sell')act($pdo,function()use($pdo,$a){
   $item=row($pdo,'SELECT * FROM items WHERE id=?',[post_int('item_id')]);$price=$item?(game_prices($pdo)[$item['slug']]??null):null;if(!$price)throw new Exception('Ezzel a piacon most nem kereskednek. Fegyvert, vértet és más felszerelést sosem.');
   if($a==='market_buy'){
    if($price[0]<1)throw new Exception('Ezt a piacon nem árulják.');
    if(in_array($item['slug'],['wheel','cart'],true))game_require_open($pdo,'campaign');
    if((int)val($pdo,'SELECT COALESCE(SUM(qty),0) FROM items')>=game_capacity($pdo,'warehouse'))throw new Exception('A raktár megtelt. Adj el valamit, vagy fejleszd a raktárt.');
    game_pay($pdo,$price[0],'Vásárlás a piacon');run($pdo,'UPDATE items SET qty=qty+1 WHERE id=?',[$item['id']]);
    return 'Megvetted: '.$item['name'].' (−'.game_money($price[0]).').';
   }
   if($price[1]<1)throw new Exception('Ezt a kereskedő nem veszi meg.');
   if(run($pdo,'UPDATE items SET qty=qty-1 WHERE id=? AND qty>0',[$item['id']])!==1)throw new Exception('Nincs több ilyen tárgy a raktárban.');
   game_add_gold($pdo,$price[1],'Eladás a piacon');return 'Eladtad: '.$item['name'].' (+'.game_money($price[1]).').';
  });

  // ---------------------------------------------------------------- Parancsnok
  if($a==='commander_equip')act($pdo,function()use($pdo){
   $slot=post_text('slot');$item=row($pdo,'SELECT * FROM items WHERE id=?',[post_int('item_id')]);if(!$item)throw new Exception('A kiválasztott tárgy nem található.');
   if(!in_array($slot,game_item_slots($item['category'],$item['slug']),true))throw new Exception('Ez a tárgy nem illik a kijelölt felszerelési helyre.');
   if(run($pdo,'UPDATE items SET qty=qty-1 WHERE id=? AND qty>0',[$item['id']])!==1)throw new Exception('A tárgy nincs a raktárban.');
   run($pdo,'UPDATE items SET qty=qty+1 WHERE id=(SELECT item_id FROM commander_equipment WHERE slot=?)',[$slot]);
   run($pdo,'INSERT INTO commander_equipment(slot,item_id) VALUES(?,?) ON CONFLICT(slot) DO UPDATE SET item_id=excluded.item_id',[$slot,$item['id']]);
   return $item['name'].' felvéve.';
  });
  if($a==='commander_unequip')act($pdo,function()use($pdo){
   $slot=post_text('slot');if(run($pdo,'UPDATE items SET qty=qty+1 WHERE id=(SELECT item_id FROM commander_equipment WHERE slot=?)',[$slot])!==1)throw new Exception('Ez a felszerelési hely üres.');
   run($pdo,'DELETE FROM commander_equipment WHERE slot=?',[$slot]);return 'A tárgy visszakerült a raktárba.';
  });
  if($a==='allocate_commander_point'||$a==='allocate_soldier_point')act($pdo,function()use($pdo,$a){
   $stat=post_text('stat');if(!isset(GAME_STAT_NAMES[$stat]))throw new Exception('Érvénytelen attribútum.');
   [$table,$id]=$a==='allocate_commander_point'?['commander',1]:['soldiers',post_int('id')];
   if(run($pdo,"UPDATE $table SET $stat=$stat+1,unspent_points=unspent_points-1 WHERE id=? AND unspent_points>0 AND $stat<".GAME_STAT_MAX,[$id])!==1)throw new Exception('Nincs elosztható pont, vagy az attribútum már a maximumon van.');
   return GAME_STAT_NAMES[$stat].' +1.';
  });
  if($a==='save_commander')act($pdo,function()use($pdo){
   // Csak admin módban: a parancsnok alapattribútumainak közvetlen átírása (0–100).
   $set=[];$v=[];foreach(array_keys(GAME_STAT_NAMES) as $f){$set[]="$f=?";$v[]=max(0,min(GAME_STAT_MAX,post_int($f,10)));}
   $name=mb_substr(post_text('name'),0,60);if($name==='')throw new Exception('A parancsnok neve kötelező.');
   run($pdo,'UPDATE commander SET '.implode(',',$set).',name=? WHERE id=1',[...$v,$name]);return 'Parancsnoki adatok mentve.';
  });
  if($a==='save_relic')act($pdo,function()use($pdo){
   $slot=max(1,min(3,post_int('slot')));$name=mb_substr(post_text('relic_name'),0,60);
   if($name===''){run($pdo,'DELETE FROM commander_relics WHERE slot=?',[$slot]);return 'A relikviahely kiürítve.';}
   run($pdo,'INSERT INTO commander_relics(slot,relic_name,description,strength,defense) VALUES(?,?,?,?,?) ON CONFLICT(slot) DO UPDATE SET relic_name=excluded.relic_name,description=excluded.description,strength=excluded.strength,defense=excluded.defense',[$slot,$name,mb_substr(post_text('description'),0,200),max(0,min(50,post_int('strength'))),max(0,min(50,post_int('defense')))]);return 'Relikvia mentve.';
  });

  // ---------------------------------------------------------------- Róma küldetései
  if($a==='quest_drop')act($pdo,function()use($pdo){
   return game_quest_drop($pdo,post_int('id'));
  });
  if($a==='urgent_help')act($pdo,fn()=>game_urgent_help($pdo)?:['progress'=>true,'message'=>'']);
  if($a==='urgent_decline')act($pdo,fn()=>game_urgent_decline($pdo));
  if($a==='saga_start')act($pdo,fn()=>game_saga_start($pdo));
  if($a==='saga_step')act($pdo,fn()=>game_saga_step($pdo)?:['progress'=>true,'message'=>'']);
  if($a==='saga_choose')act($pdo,fn()=>game_saga_choose($pdo,post_int('choice',-1)));

  // ---------------------------------------------------------------- Képességfa és tisztikar
  if($a==='talent_learn')act($pdo,fn()=>game_learn_talent($pdo,post_text('talent')));
  // Hadi tanítás, szakaszminták, célok, rendeletek, kémek és előretolt raktárak (game-army.php, game-realm.php).
  if($a==='doctrine_learn')act($pdo,fn()=>game_learn_doctrine($pdo,post_text('doctrine')));
  if($a==='design_save')act($pdo,fn()=>game_save_design($pdo,post_int('squad'),['foot'=>post_int('foot'),'ranged'=>post_int('ranged'),'horse'=>post_int('horse')]));
  if($a==='design_fill')act($pdo,fn()=>game_fill_design($pdo,post_int('squad')));
  if($a==='focus_start')act($pdo,fn()=>game_focus_start($pdo,post_text('focus')));
  if($a==='focus_finish'){require_admin_mode();act($pdo,fn()=>game_focus_done($pdo,game_simulated_time($pdo)));}
  if($a==='decree')act($pdo,fn()=>game_issue_decree($pdo,post_text('decree')));
  if($a==='spy_send')act($pdo,fn()=>game_send_spy($pdo,post_text('tribe')));
  if($a==='spy_recall')act($pdo,fn()=>game_recall_spy($pdo,post_text('tribe')));
  if($a==='spy_plot')act($pdo,fn()=>game_spy_plot($pdo,post_text('tribe')));
  if($a==='depot_build')act($pdo,fn()=>game_build_depot($pdo,post_int('q',-999),post_int('r',-999))?:['progress'=>true,'message'=>'']);
  if($a==='depot_drop')act($pdo,fn()=>game_drop_depot($pdo,post_int('q',-999),post_int('r',-999)));
  // Kutatósátor: egy CSP egy technológiára vagy egy saját tervlapra; és a tudós beosztása.
  if($a==='study')act($pdo,fn()=>game_study($pdo,post_text('key'))?:['progress'=>true,'message'=>'']);
  if($a==='draft')act($pdo,fn()=>game_draft($pdo,post_text('plan'))?:['progress'=>true,'message'=>'']);
  if($a==='scholar_appoint')act($pdo,fn()=>game_appoint_scholar($pdo,soldier_at_home($pdo,post_int('soldier_id'))));
  if($a==='scholar_dismiss')act($pdo,fn()=>game_dismiss_scholar($pdo));
  // Levelek: megnyitás, vagy az összes felugró levél félretétele olvasatlanul.
  if($a==='letter_open')act($pdo,fn()=>['letter'=>game_mail_open($pdo,post_int('id')),'message'=>'']);
  if($a==='letters_later')act($pdo,function()use($pdo){run($pdo,'UPDATE letters SET popped=1');return '';});
  if($a==='letters_read')act($pdo,function()use($pdo){run($pdo,'UPDATE letters SET popped=1,seen=1');return 'Minden levél olvasott.';});
  if($a==='talent_reset')act($pdo,fn()=>game_reset_talents($pdo));
  if($a==='officer_appoint')act($pdo,fn()=>game_appoint_officer($pdo,post_text('officer'),soldier_at_home($pdo,post_int('soldier_id'))));
  if($a==='officer_dismiss')act($pdo,fn()=>game_dismiss_officer($pdo,post_text('officer')));
  if($a==='unlock_seen')act($pdo,function()use($pdo){game_set_state($pdo,'unlock_news','[]');return '';});
  if($a==='plans_seen')act($pdo,function()use($pdo){game_plan_log_seen($pdo);return '';});
  if($a==='relic_seen')act($pdo,function()use($pdo){game_set_state($pdo,'relic_news','[]');return '';});
  if($a==='relic_place')act($pdo,fn()=>game_relic_place($pdo,post_text('relic')));
  if($a==='quest_accept'||$a==='quest_claim')act($pdo,function()use($pdo,$a){
   $q=row($pdo,'SELECT * FROM quests WHERE id=?',[post_int('id')]);if(!$q||!isset(GAME_QUESTS[$q['kind']]))throw new Exception('A küldetés nem található.');
   $rule=GAME_QUESTS[$q['kind']];if(isset($rule['lock']))game_require_open($pdo,$rule['lock']);
   return $a==='quest_accept'?game_quest_accept($pdo,$q,post_text('level','plain')):game_quest_claim($pdo,$q);
  });

  // ---------------------------------------------------------------- Kórház, istálló
  if($a==='post_assign')act($pdo,function()use($pdo){
   $p=row($pdo,"SELECT * FROM garrison_posts WHERE post_key=? AND role IN ('doctor','stable_hand')",[post_text('post')]);if(!$p||(int)$p['unlocked']!==1)throw new Exception('Ez a beosztás még nem érhető el.');if($p['soldier_id'])throw new Exception('Ez a hely már foglalt.');
   $s=soldier_at_home($pdo,post_int('soldier_id'));if(!val($pdo,'SELECT 1 FROM soldier_specialties WHERE soldier_id=? AND specialty=?',[$s['id'],$p['role']]))throw new Exception('Ide csak képzett '.($p['role']==='doctor'?'orvos':'lovász').' állítható.');
   if(val($pdo,'SELECT 1 FROM garrison_posts WHERE soldier_id=?',[$s['id']]))throw new Exception($s['name'].' már kapott beosztást.');run($pdo,'UPDATE garrison_posts SET soldier_id=? WHERE post_key=?',[$s['id'],$p['post_key']]);
   // A lovász a seregben is szolgál tovább, ezért ő nem foglalt.
   if($p['role']==='stable_hand')return $s['name'].' átvette a lovak gondozását. Mostantól '.game_horse_care($pdo).' lovat tudtok ellátni.';game_lock_soldiers($pdo,[(int)$s['id']],'post',$p['post_key'],'working',game_simulated_time($pdo));return $s['name'].' átvette a kórházi szolgálatot.';
  });
  if($a==='post_clear')act($pdo,function()use($pdo){
   $key=post_text('post');if(run($pdo,'UPDATE garrison_posts SET soldier_id=NULL WHERE post_key=? AND soldier_id IS NOT NULL',[$key])!==1)throw new Exception('Ezen a helyen nincs senki.');game_release_mission($pdo,'post',$key);return str_starts_with($key,'stable')?'A lovász letette a szolgálatot az istállóban.':'Az orvos visszatért az alakulatához.';
  });
  if($a==='horse_buy')act($pdo,function()use($pdo){
   $have=(int)val($pdo,'SELECT COUNT(*) FROM horses');if($have>=game_building_places($pdo,'stable'))throw new Exception('Az istálló megtelt. Előbb bővítsd.');
   if($have>=game_horse_care($pdo))throw new Exception('Nincs, aki több lovat ellásson: most '.game_horse_care($pdo).' lóra futja. Képezz lovászt a Gyakorlótéren, és állítsd munkába az Istállóban.');
   $price=game_horse_prices($pdo)[0];game_pay($pdo,$price,'Lóvásárlás');$name=game_horse_name($pdo);run($pdo,'INSERT INTO horses(name,condition) VALUES(?,100)',[$name]);return 'Új ló az istállóban: '.$name.' (−'.game_money($price).').';
  });
  if($a==='horse_sell')act($pdo,function()use($pdo){
   $id=post_int('id');$h=array_values(array_filter(game_free_horses($pdo),static fn(array $h):bool=>(int)$h['id']===$id))[0]??null;if(!$h)throw new Exception('Ez a ló nincs itthon, vagy már van gazdája.');
   run($pdo,'DELETE FROM horses WHERE id=?',[$id]);$price=game_horse_prices($pdo)[1];game_add_gold($pdo,$price,'Lóeladás');return $h['name'].' eladva (+'.game_money($price).').';
  });

  if($a==='horse_give')act($pdo,fn()=>game_give_horse($pdo,soldier_at_home($pdo,post_int('soldier_id')),post_int('horse_id')));

  // ---------------------------------------------------------------- Laktanya
  if($a==='create_squad')act($pdo,function()use($pdo){
   $name=mb_substr(post_text('name'),0,32);if($name==='')throw new Exception('Adj meg egy alakulatnevet.');if((int)val($pdo,'SELECT COUNT(*) FROM squad_names')>=GAME_SQUADS_MAX)throw new Exception('Legfeljebb '.GAME_SQUADS_MAX.' alakulatod lehet.');
   run($pdo,'INSERT INTO squad_names(squad,name) SELECT MAX(squad)+1,? FROM squad_names',[$name]);return 'Megalakult: '.$name.'. Legalább négy katona kell bele az induláshoz.';
  });
  if($a==='rename_squad')act($pdo,function()use($pdo){
   $name=mb_substr(post_text('name'),0,32);if($name==='')throw new Exception('Adj meg egy alakulatnevet.');
   if(run($pdo,'UPDATE squad_names SET name=? WHERE squad=?',[$name,post_int('squad',-1)])!==1)throw new Exception('Az alakulat nem található.');return 'Az alakulat neve elmentve.';
  });
  if($a==='assign_gear')act($pdo,function()use($pdo){
   $soldier=soldier_at_home($pdo,post_int('soldier_id'));$item=row($pdo,'SELECT * FROM items WHERE id=?',[post_int('item_id')]);
   if(!$item||!game_soldier_can_carry($item))throw new Exception('Ez a tárgy nem adható a katonához.');
   if($item['category']==='bow'&&$soldier['class']!==GAME_BOW_CLASS)throw new Exception('Íjat csak a sagittarius, vagyis az íjász viselhet.');
   $dagger=static fn(string $slug):bool=>game_gear($slug)['base']==='dagger';
   if($item['category']==='weapon'&&$soldier['combat_role']!=='melee'&&!in_array(game_gear($item['slug'])['base'],GAME_ANY_ROLE_WEAPONS,true))throw new Exception('A lövészek csak tőrt viselhetnek fegyverként.');if($item['category']==='shield'&&$soldier['combat_role']!=='melee')throw new Exception('Az íjhoz és a parittyához két kéz kell: a lövész nem viselhet pajzsot.');
   $q=$pdo->prepare('SELECT i.id,i.slug,i.category,sg.qty FROM soldier_gear sg JOIN items i ON i.id=sg.item_id WHERE sg.soldier_id=?');$q->execute([$soldier['id']]);$owned=$q->fetchAll(PDO::FETCH_ASSOC);
   if(isset(GAME_PACK_ITEMS[$item['slug']])){
    if(run($pdo,'UPDATE items SET qty=qty-1 WHERE id=? AND qty>0',[$item['id']])!==1)throw new Exception('Nincs több ilyen tárgy a raktárban.');
    game_load_change($pdo,(int)$soldier['id'],$item['slug'],1);return $soldier['name'].' viszi: '.$item['name'].'.';
   }
   $worn=array_filter($owned,static fn(array $o):bool=>!isset(GAME_PACK_ITEMS[$o['slug']]));$bonuses=game_item_bonuses($pdo);
   // Pugio: a közelharcos a fegyvere mellé egy tőrt is kaphat.
   $pugio=$soldier['combat_role']==='melee'&&game_building_level($pdo,'barracks')>=3;
   foreach($worn as $o)if($bonuses[(int)$o['id']]['type']===$bonuses[(int)$item['id']]['type']&&!($pugio&&$dagger($o['slug'])!==$dagger($item['slug'])))throw new Exception('Ebből a felszereléstípusból már van a katonánál.');
   if(!in_array($item['category'],['helmet','shield','bow'],true)&&game_load_room(game_loads($pdo)[(int)$soldier['id']],$item['slug'],0)<1)throw new Exception('Egy katonánál legfeljebb '.GAME_CARRY_MAX.' holmi lehet, a fegyverét és a vértjét is beleszámolva. Előbb vegyél el tőle valamit.');
   if(run($pdo,'UPDATE items SET qty=qty-1 WHERE id=? AND qty>0',[$item['id']])!==1)throw new Exception('Nincs több ilyen tárgy a raktárban.');
   run($pdo,'INSERT INTO soldier_gear(soldier_id,item_id,qty) VALUES(?,?,1)',[$soldier['id'],$item['id']]);return $soldier['name'].' megkapta: '.$item['name'].'.';
  });
  if($a==='remove_gear')act($pdo,function()use($pdo){
   $gear=row($pdo,'SELECT * FROM soldier_gear WHERE id=?',[post_int('gear_id')]);if(!$gear)throw new Exception('A felszerelés nem található.');soldier_at_home($pdo,(int)$gear['soldier_id']);
   $slug=(string)val($pdo,'SELECT slug FROM items WHERE id=?',[$gear['item_id']]);
   // A málhából egyesével kerül vissza a holmi.
   if(isset(GAME_PACK_ITEMS[$slug]))game_load_change($pdo,(int)$gear['soldier_id'],$slug,-1);else run($pdo,'DELETE FROM soldier_gear WHERE id=?',[$gear['id']]);run($pdo,'UPDATE items SET qty=qty+1 WHERE id=?',[$gear['item_id']]);return 'A felszerelés visszakerült a raktárba.';
  });
  if($a==='move_soldier')act($pdo,function()use($pdo){
   $s=soldier_at_home($pdo,post_int('id'));$to=post_int('squad',-1);$from=(int)$s['squad'];
   $name=val($pdo,'SELECT name FROM squad_names WHERE squad=?',[$to]);if($name===false)throw new Exception('A célalakulat nem létezik.');
   if($from===$to)return $s['name'].' már ebben az alakulatban van.';
   if(val($pdo,'SELECT 1 FROM soldiers s JOIN soldier_missions m ON m.soldier_id=s.id WHERE s.squad=? AND m.mission_type IN '.game_road_sql().' LIMIT 1',[$to]))throw new Exception('Olyan szakaszba nem helyezhetsz át katonát, amelynek tagjai küldetésen vannak.');
   // Két vezető nem szolgálhat egy alakulatban: így egyikük sem veszíti el a beosztását.
   if((int)$s['leader']===1&&($clash=game_leader_clash($pdo,$to))!=='')throw new Exception($s['name'].' nem helyezhető át. '.$clash);
   run($pdo,'UPDATE soldiers SET squad=? WHERE id=?',[$to,$s['id']]);
   // A vezető a régi alakulatát elhagyja, és ott veszi át a vezetést, ahol még nincs vezető.
   run($pdo,'DELETE FROM squad_leaders WHERE soldier_id=?',[$s['id']]);if((int)$s['leader']===1)run($pdo,'INSERT OR IGNORE INTO squad_leaders(squad,soldier_id) VALUES(?,?)',[$to,$s['id']]);return $s['name'].' új helye: '.$name.'.';
  });
  // A hadjárathoz hiányzó holmi a raktárból a katonákhoz: mindig az kapja, akinél a legkevesebb holmi van.
  if($a==='pack_load')act($pdo,function()use($pdo){
   $province=(string)val($pdo,'SELECT name FROM provinces WHERE id=?',[post_int('province_id')]);if($province==='')throw new Exception('A provincia nem található.');
   $single=post_text('kind')==='soldier';$ids=$single?[(int)soldier_for_road($pdo,post_int('soldier_id'))['id']]:ready_squad($pdo,post_int('squad'));$missing=$heavy=[];$moved=0;
   foreach(game_campaign_missing($pdo,$province,$ids,$single) as $slug=>$n){$item=row($pdo,'SELECT id,name,qty FROM items WHERE slug=?',[$slug]);$take=min($n,(int)$item['qty']);$got=$take?game_load_spread($pdo,$ids,$slug,$take):0;
    if($got){run($pdo,'UPDATE items SET qty=qty-? WHERE id=?',[$got,$item['id']]);$moved+=$got;}if($take<$n)$missing[]=($n-$take).' '.mb_strtolower($item['name']);if($got<$take)$heavy[]=($take-$got).' '.mb_strtolower($item['name']);}
   $why=trim(($missing?'A raktárból hiányzik: '.implode(', ',$missing).'.':'').($heavy?' Nem fér el a katonáknál: '.implode(', ',$heavy).'. Egynél legfeljebb '.GAME_CARRY_MAX.' holmi lehet.':''));
   if(!$moved&&$why)throw new Exception($why);return $why?'Részben felmálháztak. '.$why:'Minden a katonáknál van, az egység indulhat.';
  });
  if($a==='appoint_leader')act($pdo,function()use($pdo){
   $s=soldier_at_home($pdo,post_int('id'));if((int)$s['leader']!==1)throw new Exception($s['name'].' nem végzett vezetőképzést.');
   if(($clash=game_leader_clash($pdo,(int)$s['squad']))!=='')throw new Exception($clash);run($pdo,'DELETE FROM squad_leaders WHERE soldier_id=?',[$s['id']]);run($pdo,'INSERT INTO squad_leaders(squad,soldier_id) VALUES(?,?)',[$s['squad'],$s['id']]);return $s['name'].' átvette az alakulat vezetését.';
  });
  if($a==='leader_order')act($pdo,function()use($pdo){
   $l=row($pdo,'SELECT l.soldier_id FROM squad_leaders l WHERE l.squad=?',[post_int('squad',-1)]);if(!$l)throw new Exception('Ennek az alakulatnak nincs vezetője.');
   $s=soldier_at_home($pdo,(int)$l['soldier_id']);$o=post_text('order');if(!isset(GAME_LEADER_ORDERS[$o]))throw new Exception('Ismeretlen utasítás.');
   run($pdo,'UPDATE squad_leaders SET focus=? WHERE soldier_id=?',[$o,$s['id']]);return $s['name'].' új utasítása: '.mb_strtolower(GAME_LEADER_ORDERS[$o]['name']).'.';
  });
  if($a==='campfire')act($pdo,function()use($pdo){
   $day=game_state_int($pdo,'day_counter');$last=game_state_int($pdo,'campfire_day',-1000);if($day<$last+GAME_CAMPFIRE_EVERY)throw new Exception('Tábortüzet hetente egyszer gyújthattok. Legközelebb '.($last+GAME_CAMPFIRE_EVERY-$day).' nap múlva.');
   $home=array_map('intval',$pdo->query('SELECT id FROM soldiers WHERE id NOT IN (SELECT soldier_id FROM soldier_missions WHERE mission_type=\'work\' OR mission_type IN '.game_road_sql().')')->fetchAll(PDO::FETCH_COLUMN));if(!$home)throw new Exception('Most senki sincs itthon.');
   if(run($pdo,"UPDATE items SET qty=qty-? WHERE slug='brushwood' AND qty>=?",[GAME_CAMPFIRE_BRUSHWOOD,GAME_CAMPFIRE_BRUSHWOOD])!==1)throw new Exception('A tábortűzhöz '.GAME_CAMPFIRE_BRUSHWOOD.' rőzse kell.');
   game_change_morale($pdo,$home,GAME_CAMPFIRE_MORALE);game_set_state($pdo,'campfire_day',(string)$day);return 'Fellobbant a tábortűz: +'.GAME_CAMPFIRE_MORALE.' morál '.count($home).' katonának.';
  });

  // ---------------------------------------------------------------- Gyakorlótér
  if($a==='train_soldier')act($pdo,function()use($pdo){
   $s=soldier_at_home($pdo,post_int('id'));$key=post_text('drill');$drill=GAME_DRILLS[$key]??null;if(!$drill)throw new Exception('Ismeretlen gyakorlat.');
   if($drill['role']!==null&&$drill['role']!==$s['combat_role'])throw new Exception('Ehhez a gyakorlathoz másik harci szerep szükséges.');
   $stat=$drill['stat'];if((int)$s[$stat]>=GAME_STAT_MAX)throw new Exception('Ez az attribútum már a maximumon van.');
   $cost=game_drill_cost($key,(int)$s[$stat],(int)$s['leader']+(int)(game_building_level($pdo,'training')>=4)+(int)game_officer($pdo,'optio'));if($wait=pay_step($pdo,'drill:'.$s['id'].':'.$key,$cost))return $wait;
   run($pdo,"UPDATE soldiers SET $stat=$stat+1 WHERE id=?",[$s['id']]);run($pdo,'INSERT INTO training_log(squad,drill,stat,cost) VALUES(?,?,?,?)',[$s['squad'],$drill['name'],$stat,$cost]);
   game_award_commander_xp($pdo,GAME_COMMANDER_XP['drill']);return $s['name'].': '.GAME_STAT_NAMES[$stat].' +1.';
  });
  if($a==='start_training')act($pdo,function()use($pdo){
   $kind=post_text('kind');$s=soldier_at_home($pdo,post_int('soldier_id'));game_training_check($pdo,$kind,$s);$rule=GAME_TRAININGS[$kind];
   if($wait=pay_step($pdo,'training:'.$kind.':'.$s['id'],$rule['csp']))return $wait;$now=game_simulated_time($pdo);
   run($pdo,'INSERT INTO trainings(soldier_id,kind,started_at,finish_day) VALUES(?,?,?,?)',[$s['id'],$kind,$now,game_state_int($pdo,'day_counter')+$rule['days']]);game_lock_soldiers($pdo,[(int)$s['id']],'training',(string)$s['id'],'training',$now);
   return $s['name'].' megkezdte a kiképzést: '.$rule['name'].'.';
  });
  if($a==='start_recruit_training')act($pdo,function()use($pdo){
   $ids=[post_int('soldier_a'),post_int('soldier_b')];if($ids[0]===$ids[1])throw new Exception('Két külön katonát kell kijelölni.');
   $role=post_text('role','Pedes');$unit=GAME_UNITS[$role]??null;if(!$unit)throw new Exception('Ismeretlen csapatnem.');if($unit['need']&&game_building_level($pdo,$unit['need'][0])<$unit['need'][1])throw new Exception($role.': '.['stable'=>'az istálló','training'=>'a Gyakorlótér'][$unit['need'][0]].' '.$unit['need'][1].'. szintje kell hozzá.');
   if((int)val($pdo,'SELECT level FROM commander WHERE id=1')<($unit['lead']??1))throw new Exception($role.': '.$unit['lead'].'. szintű parancsnok kell hozzá.');
   if(val($pdo,'SELECT status FROM recruit_training WHERE id=1')!=='idle')throw new Exception('Előbb a mostani kiképzést kell befejezni.');
   if((int)val($pdo,'SELECT COUNT(*) FROM soldiers')>=game_capacity($pdo,'barracks'))throw new Exception('A laktanya megtelt. Előbb növeld a férőhelyét.');
   $crew=[soldier_at_home($pdo,$ids[0]),soldier_at_home($pdo,$ids[1])];
   foreach(array_count_values(array_column($crew,'squad')) as $squad=>$leaving){if((int)$squad===0)continue;
    if((int)val($pdo,'SELECT COUNT(*) FROM soldiers WHERE squad=? AND id NOT IN (SELECT soldier_id FROM soldier_missions)',[$squad])-$leaving<4)throw new Exception('A kiképzés alatt is legalább négy katonának kell maradnia minden szakaszban.');}
   // Az eques a kiképzés kezdetétől az istálló egyik szabad lováé; nélküle el sem kezdheti.
   $horse=null;if($role==='Eques'){$horse=ready_horse($pdo,post_int('horse_id'));if(!$horse)throw new Exception('Az equeshez válassz egy szabad lovat az istállóból.');}
   // A pénz az első ütemben fogy el, a CSP egyesével.
   if($unit['gold']&&game_step_paid($pdo,'recruit:'.$role)===0)game_pay($pdo,$unit['gold'],'Újoncképzés');if($wait=pay_step($pdo,'recruit:'.$role,$unit['csp']))return $wait;
   $day=game_state_int($pdo,'day_counter');$started=game_simulated_time($pdo);$days=game_building_level($pdo,'training')>=6?1:2;$finish=later((string)val($pdo,"SELECT v FROM game_state WHERE k='next_day_at'"),24*($days-1));
   run($pdo,"UPDATE recruit_training SET started_at=?,finish_at=?,finish_day=?,squad_a=?,squad_b=?,instructor_a=?,instructor_b=?,recruit_role=?,horse_id=?,status='training' WHERE id=1",[$started,$finish,$day+$days,$crew[0]['squad'],$crew[1]['squad'],$ids[0],$ids[1],$role,$horse]);
   game_lock_soldiers($pdo,$ids,'recruit_training','1','training',$started);return 'Az újonc kiképzése megkezdődött.';
  });
  if($a==='claim_recruit')act($pdo,function()use($pdo){
   $r=row($pdo,'SELECT * FROM recruit_training WHERE id=1');if($r['status']!=='completed')throw new Exception('A kiképzés még nem fejeződött be.');
   if((int)val($pdo,'SELECT COUNT(*) FROM soldiers')>=game_capacity($pdo,'barracks'))throw new Exception('A laktanya megtelt. Előbb növeld a férőhelyét.');
   $class=isset(GAME_UNITS[$r['recruit_role']])?$r['recruit_role']:'Pedes';
   ['name'=>$name,'trait'=>$trait]=game_new_soldier($pdo,$class,0,game_rank($pdo)['recruit']+(int)game_officer($pdo,'optio')+game_bonus($pdo,'recruit'),(int)(game_building_level($pdo,'training')>=2),(int)$r['horse_id']?:null);
   $pdo->exec("UPDATE recruit_training SET status='idle',started_at=NULL,finish_at=NULL,finish_day=NULL,squad_a=NULL,squad_b=NULL,instructor_a=NULL,instructor_b=NULL,horse_id=NULL WHERE id=1");
   return $name.' ('.mb_strtolower($class).') megérkezett a Helyőrségbe. Jelleme: '.mb_strtolower(GAME_TRAITS[$trait][0]).'.';
  });

  // ---------------------------------------------------------------- Világtérkép
  if($a==='map_explore')act($pdo,function()use($pdo){
   $q=post_int('q',-1);$r=post_int('r',-1);$squad=post_int('squad');
   $found=val($pdo,'SELECT discovered FROM map_hexes WHERE q=? AND r=?',[$q,$r]);if($found===false)throw new Exception(game_gallia_is_sea($q,$r)?'A tengerre nem küldhetsz szakaszt.':'Ez a föld a birodalom határán túl van.');if((int)$found===1)throw new Exception('Ezt a hexát már felfedeztétek.');
   if(val($pdo,"SELECT 1 FROM map_expeditions WHERE q=? AND r=?",[$q,$r]))throw new Exception('Ide már úton van egy szakasz.');
   if(!game_can_explore($pdo,$q,$r))throw new Exception('Idáig még nem ér el a területetek. Csak olyan mezőre küldhetsz szakaszt, amely a helyőrségtől összefüggően felderített terület mellett van.');
   $ids=ready_squad($pdo,$squad);if(count($ids)>GAME_QUEST_MEN)game_set_state($pdo,'stat_big_trips',(string)(game_state_int($pdo,'stat_big_trips')+1));$home=row($pdo,'SELECT q,r FROM map_hexes WHERE is_home=1');
   $hours=game_passage_hours($pdo,$q,$r,game_explore_hours(game_hex_distance((int)$home['q'],(int)$home['r'],$q,$r)));$hours=game_scout_hours($pdo,$ids,$hours);foreach(game_own_horses($pdo,$ids) as $h)game_tire_horse($pdo,$h,GAME_MOUNTED['tire']);$started=game_simulated_time($pdo);$arrival=later($started,$hours);$return=later($started,2*$hours);
   run($pdo,"INSERT INTO map_expeditions(q,r,squad,started_at,arrival_at,return_at,status) VALUES(?,?,?,?,?,?,'outbound')",[$q,$r,$squad,$started,$arrival,$return]);
   foreach($ids as $id)run($pdo,'INSERT INTO map_expedition_soldiers(q,r,soldier_id,origin_squad) VALUES(?,?,?,?)',[$q,$r,$id,$squad]);
   game_lock_soldiers($pdo,$ids,'map_expedition',$q.':'.$r,'outbound',$started);
   return ['arrival_at'=>$arrival,'return_at'=>$return,'message'=>'A szakasz elindult. A hexa '.$hours.' óra múlva tárul fel, a szakasz '.(2*$hours).' óra múlva ér haza.'];
  });
  if($a==='map_edit')act($pdo,function()use($pdo){
   $q=post_int('q',-1);$r=post_int('r',-1);$terrain=post_text('terrain');$npc=post_text('npc_name');$commander=post_text('commander_name','Ismeretlen parancsnok');$troops=post_int('troop_count',12);
   if(!in_array($terrain,['plains','forest','mountain','garrison'],true))throw new Exception('Érvénytelen terep.');
   if($terrain==='garrison'&&$npc==='')$npc='Ismeretlen helyőrség';if(mb_strlen($npc)>60||mb_strlen($commander)>80||$troops<0||$troops>100000)throw new Exception('Érvénytelen helyőrségi adat.');
   $old=row($pdo,'SELECT is_home,place_name,terrain FROM map_hexes WHERE q=? AND r=?',[$q,$r]);if(!$old)throw new Exception('A hexa nem található.');if((int)$old['is_home']===1)throw new Exception('A saját helyőrség központi hexája nem szerkeszthető.');
   $place=$terrain==='garrison'?$npc:($terrain==='forest'?($old['terrain']==='forest'&&$old['place_name']!==''?$old['place_name']:player_game_roman_name('forest')):'');
   run($pdo,'UPDATE map_hexes SET terrain=?,npc_name=?,place_name=? WHERE q=? AND r=?',[$terrain,$terrain==='garrison'?$npc:'',$place,$q,$r]);
   if($terrain!=='garrison'){run($pdo,'DELETE FROM npc_garrisons WHERE q=? AND r=?',[$q,$r]);return 'A hexa mentve.';}
   // Átnevezéskor a helyőrség megtartja a kapcsolatpontjait és a kölcsöneit.
   $rel=val($pdo,'SELECT relation_id FROM npc_garrisons WHERE q=? AND r=?',[$q,$r]);
   if($rel===false){run($pdo,'INSERT INTO diplomacy_relations(name,score) VALUES(?,0) ON CONFLICT(name) DO NOTHING',[$npc]);$rel=val($pdo,'SELECT id FROM diplomacy_relations WHERE name=?',[$npc]);}
   run($pdo,'INSERT INTO npc_garrisons(q,r,name,commander_name,troop_count,relation_id,trait) VALUES(?,?,?,?,?,?,?) ON CONFLICT(q,r) DO UPDATE SET name=excluded.name,commander_name=excluded.commander_name,troop_count=excluded.troop_count',[$q,$r,$npc,$commander,$troops,(int)$rel,game_random_virtue()]);
   return 'A hexa mentve.';
  });

  // Munka: egy-két ember a földeken, vagy egy egész szakasz a favágáson.
  if($a==='field_work')act($pdo,function()use($pdo){
   [$q,$r,$far]=work_hex($pdo,'plains');if($far!==1)throw new Exception('Csak a helyőrség melletti mezőket művelhetitek.');
   $ids=post_ids('soldiers');if(!$ids||count($ids)>GAME_FIELD['crew'])throw new Exception('Egy mezőre egy vagy két katonát küldhetsz.');$men=array_map(static fn(int $id):array=>soldier_for_road($pdo,$id),$ids);
   game_spend($pdo,'csp',GAME_FIELD['csp'],'Nincs elég CSP: '.GAME_FIELD['csp'].' kell.');$season=GAME_SEASONS[game_season(game_state_int($pdo,'day_counter'))];game_start_work($pdo,'field',$q,$r,$ids,$season['hours'],(int)$men[0]['squad'],$season['yield']);
   return implode(' és ',array_column($men,'name')).' kiment a földekre. '.$season['hours'].' óra múlva '.(count($ids)*$season['yield']+count(array_keys(array_column($men,'trait'),'farmer'))).' láda ellátmánnyal'.(game_bonus($pdo,'field')?' (és még +'.game_bonus($pdo,'field').')':'').' jön'.(count($ids)>1?'nek':'').'.';
  });
  if($a==='mine_work')act($pdo,function()use($pdo){
   [$q,$r,$far]=work_hex($pdo,'mountain');$ids=post_ids('soldiers');if(!$ids||count($ids)>GAME_MINE['crew'])throw new Exception('A bányába legfeljebb '.GAME_MINE['crew'].' katonát küldhetsz.');
   $men=array_map(static fn(int $id):array=>soldier_for_road($pdo,$id),$ids);$hours=GAME_MINE['hours']+GAME_MINE['per_hex']*max(0,$far-1);
   game_spend($pdo,'csp',GAME_MINE['csp'],'Nincs elég CSP: '.GAME_MINE['csp'].' kell.');game_start_work($pdo,'mine',$q,$r,$ids,$hours,(int)$men[0]['squad']);
   return count($ids).' katona elindult a hegyre. '.$hours.' óra múlva hozzák az ércet és a szenet.';
  });
  if($a==='start_style')act($pdo,fn()=>game_start_style($pdo,soldier_at_home($pdo,post_int('soldier_id')),post_text('style')));
  if($a==='wood_cut')act($pdo,function()use($pdo){
   [$q,$r,$far]=work_hex($pdo,'forest');$ids=post_ids('soldiers');if(!$ids||count($ids)>GAME_WOODCUT['crew'])throw new Exception('Favágásra legfeljebb '.GAME_WOODCUT['crew'].' katonát küldhetsz.');
   $men=array_map(static fn(int $id):array=>soldier_for_road($pdo,$id),$ids);$hours=GAME_WOODCUT['hours']+GAME_WOODCUT['per_hex']*max(0,$far-1);
   game_spend($pdo,'csp',GAME_WOODCUT['csp'],'Nincs elég CSP: '.GAME_WOODCUT['csp'].' kell.');game_start_work($pdo,'wood',$q,$r,$ids,$hours,(int)$men[0]['squad']);return count($ids).' katona elindult fát vágni. '.$hours.' óra múlva hozzák a farönköket.';
  });

  // ---------------------------------------------------------------- Erdei és hegyi felderítőút
  if($a==='journey_start')act($pdo,function()use($pdo){
   $j=row($pdo,'SELECT * FROM journey WHERE id=1');if($j['status']==='active'||has_animals($pdo))throw new Exception('A felderítőút már folyamatban van.');
   if(game_state_int($pdo,'csp')<1)throw new Exception('Nincs elegendő CSP.');
   $squad=post_int('squad',1);$ids=ready_squad($pdo,$squad);$horses=trip_horses($pdo,$ids);
   $route=game_pick_route($pdo,post_int('q',-1),post_int('r',-1),post_text('route'));if($route['place']==='mountain')game_require_open($pdo,'mountain');if(count($ids)>GAME_QUEST_MEN)game_set_state($pdo,'stat_big_trips',(string)(game_state_int($pdo,'stat_big_trips')+1));
   game_set_state($pdo,'journey_ally','');if($ally=post_int('ally')){if($route['kind']!=='long')throw new Exception('A szomszédok csak veszélyes ösvényre küldenek harcosokat.');game_set_state($pdo,'journey_ally',json_encode($ally=game_joint_ask($pdo,$ally,'trip'),JSON_UNESCAPED_UNICODE));}
   foreach($horses as $h)run($pdo,'INSERT INTO journey_horses(horse_id) VALUES(?)',[$h]);
   run($pdo,"UPDATE journey SET step=0,status='active',squad=?,place=? WHERE id=1",[$squad,$route['place']]);game_journey_clear($pdo);
   game_lock_soldiers($pdo,$ids,'forest_journey','1','outbound',game_simulated_time($pdo));return 'Elindultatok: '.$route['name'].'.'.($ally?' Veletek tart '.$ally['men'].' harcos innen: '.$ally['name'].'.':'');
  });
  if($a==='journey_step')act($pdo,function()use($pdo){
   $j=active_journey($pdo);if(has_animals($pdo))throw new Exception('Ellenség állja el az utat: harcolj, vagy térj ki előle.');
   $route=game_route($pdo);$last=(int)$route['csp'];
   // Az utolsó állomáson, az őr után a jutalom átvétele már ingyenes.
   if((int)$j['step']>=$last)return game_route_reward($pdo)+['step'=>$last,'animals'=>[]];
   game_spend($pdo,'csp',1,'Nincs elegendő CSP a következő állomáshoz.');
   $mountain=$j['place']==='mountain';$step=(int)$j['step']+1;run($pdo,'UPDATE journey SET step=? WHERE id=1',[$step]);
   if($step>=$last){
    if((float)$route['guard']<=0)return game_route_reward($pdo)+['step'=>$last,'animals'=>[]];
    $names=$mountain?game_spawn_monsters($pdo,$step,$route['kind'],(float)$route['guard'],true):game_spawn_beasts($pdo,$step,false,(float)$route['guard'],$route['animal']);game_journey_note($pdo,'','','');
    return ['step'=>$step,'animals'=>$names,'message'=>'Az ösvény végét őrzik: '.implode(', ',$names).'.'];
   }
   if(random_int(1,100)<=(int)$route['meet']+($mountain?5:0)&&($names=$mountain?game_spawn_monsters($pdo,$step,$route['kind'],(float)$route['danger'],false):game_spawn_beasts($pdo,$step,false,(float)$route['danger'],isset($route['beast'])&&random_int(1,100)<=$route['beast'][1]?$route['beast'][0]:null))){
    game_journey_note($pdo,'','','');
    return ['step'=>$step,'animals'=>$names,'message'=>($mountain?'Szörnyekbe':'Állatokba').' botlottatok: '.implode(', ',$names).'.'];
   }
   game_journey_moment($pdo,$mountain);return ['step'=>$step,'animals'=>[],'message'=>''];
  });
  if($a==='journey_dig')act($pdo,function()use($pdo){active_journey($pdo);game_journey_dig($pdo);return '';});
  // Csata az ösvényen: a választott harcmodorral, egyben lezajlik.
  if($a==='forest_fight')act($pdo,function()use($pdo){
   if(!has_animals($pdo))throw new Exception('Nincs kivel harcolni.');
   $ids=game_mission_soldiers($pdo,'forest_journey','1');if(!$ids)throw new Exception('Nincs harcképes katona a szakaszban.');
   $f=game_fight_open($pdo,$ids,post_text('style','acies'),val($pdo,'SELECT place FROM journey WHERE id=1')==='mountain');
   if(val($pdo,"SELECT 1 FROM forest_encounters WHERE status='active' AND life<1 LIMIT 1"))game_spend($pdo,'csp',GAME_CLASH_AGAIN_CSP,'Az újabb rohamhoz '.GAME_CLASH_AGAIN_CSP.' CSP kell.');
   game_fight_finish($f);
   return fight_go($pdo,$f);
  });
  if($a==='journey_evade')act($pdo,function()use($pdo){
   if(!has_animals($pdo))throw new Exception('Nincs ki elől kitérni.');if(!game_squad_has($pdo,game_mission_soldiers($pdo,'forest_journey','1'),'rope'))game_spend($pdo,'csp',1,'A kitéréshez 1 CSP kell.');
   $pdo->exec("UPDATE forest_encounters SET status='resolved',result='kitérés' WHERE status='active'");$j=row($pdo,'SELECT * FROM journey WHERE id=1');if($j['status']!=='active')game_finish_journey($pdo);
   elseif((int)$j['step']>=(int)($route=game_route($pdo))['csp']){game_save_route($pdo,['evaded'=>true]+$route);return 'Kikerültétek az ösvény őreit. A pénz fele így is a tiétek.';}
   return 'Nagy ívben kikerültétek őket.';
  });
  if($a==='journey_abort')act($pdo,function()use($pdo){active_journey($pdo);game_finish_journey($pdo);return 'A szakasz visszafordult és hazatért.';});

  // ---------------------------------------------------------------- Hadjáratok
  if($a==='campaign_send')act($pdo,function()use($pdo){
   $province=val($pdo,'SELECT name FROM provinces WHERE id=?',[post_int('province_id')]);if(!$province)throw new Exception('A provincia nem található.');
   if(!game_province_open($pdo,$province))throw new Exception($province.' még zárva van. Későbbi döntéseid nyithatják meg.');
   if($other=val($pdo,'SELECT p.name FROM campaign_assignments ca JOIN provinces p ON p.id=ca.province_id WHERE ca.province_id<>? LIMIT 1',[post_int('province_id')]))throw new Exception('Egyszerre egy hadjárat folyhat, most itt szolgáltok: '.$other.'. Ide küldhetsz még egységet, vagy hívd haza őket.');
   $kind=post_text('kind');if(!in_array($kind,['soldier','squad'],true))throw new Exception('Ismeretlen hadjárati egység.');
   $days=(GAME_PROVINCES[$province]??GAME_PROVINCE_DEFAULT)['days'];$commander=post_int('commander')===1;
   if($commander&&val($pdo,'SELECT 1 FROM campaign_assignments WHERE commander_id IS NOT NULL LIMIT 1'))throw new Exception('A parancsnok már egy másik hadjáratot vezet.');
   $soldierId=null;$squad=null;
   if($kind==='soldier'){
    $s=soldier_for_road($pdo,post_int('soldier_id'));$ids=[$soldierId=(int)$s['id']];
    if((int)val($pdo,'SELECT COUNT(*) FROM soldiers WHERE squad=? AND id NOT IN (SELECT soldier_id FROM soldier_missions)',[$s['squad']])<=4)throw new Exception('A szakaszban legalább négy katonának itthon kell maradnia. Küldd el a teljes szakaszt, vagy válassz mást.');
   }else{$squad=post_int('squad');$ids=ready_squad($pdo,$squad);}
   $horses=trip_horses($pdo,$ids);
   $started=game_simulated_time($pdo);
   run($pdo,"INSERT INTO campaign_assignments(province_id,soldier_id,squad,return_days,commander_id,created_at,arrival_at,status) VALUES(?,?,?,?,?,?,?,'outbound')",[post_int('province_id'),$soldierId,$squad,$days,$commander?1:null,$started,later($started,24*$days)]);
   $id=(int)$pdo->lastInsertId();foreach($horses as $h)run($pdo,'INSERT INTO campaign_horses(horse_id,campaign_id) VALUES(?,?)',[$h,$id]);
   if($ally=post_int('ally')){$ally=game_joint_ask($pdo,$ally,'campaign');run($pdo,'UPDATE campaign_assignments SET ally_id=?,ally_men=? WHERE id=?',[$ally['id'],$ally['men'],$id]);}
   game_pack_for_campaign($pdo,$id,$province,$ids,$kind==='soldier');game_lock_soldiers($pdo,$ids,'campaign',(string)$id,'outbound',$started);
   return ['days'=>$days,'message'=>'Az egység útnak indult ('.$province.'). Menetidő: '.$days.' nap.'.($ally?' Veletek tart '.$ally['men'].' harcos innen: '.$ally['name'].'.':'')];
  });
  if($a==='campaign_return')act($pdo,function()use($pdo){
   $c=row($pdo,'SELECT * FROM campaign_assignments WHERE id=?',[post_int('id')]);if(!$c)throw new Exception('A hadjárati egység nem található.');if($c['status']==='returning')throw new Exception('Az egység már visszaúton van.');
   $now=game_simulated_time($pdo);$service=0;$seconds=max(1,(int)$c['return_days'])*86400;
   // Az út közben visszahívott egység csak annyi ideig jön haza, amennyit addig megtett.
   if($c['status']==='outbound'&&$c['created_at'])$seconds=max(3600,min($seconds,strtotime($now.' UTC')-strtotime($c['created_at'].' UTC')));else $service=game_service_days($c['arrival_at'],$now);
   $return=gmdate('Y-m-d H:i:s',strtotime($now.' UTC')+$seconds);
   run($pdo,"UPDATE campaign_assignments SET return_at=?,service_days=?,status='returning' WHERE id=?",[$return,$service,$c['id']]);
   run($pdo,"UPDATE soldier_missions SET status='returning',available_at=? WHERE mission_type='campaign' AND mission_ref=?",[$return,(string)$c['id']]);
   return ['return_at'=>$return,'message'=>$service?'A visszaút megkezdődött, '.$service.' szolgálati nap jutalmával.':'Az egység visszafordult. Szolgálati nap nélkül nem jár jutalom.'];
  });

  // ---------------------------------------------------------------- Diplomácia
  if($a==='diplomacy_action')act($pdo,function()use($pdo){
   $id=post_int('id');$day=game_state_int($pdo,'day_counter');
   $g=row($pdo,'SELECT g.name,g.trait,d.last_envoy_day FROM npc_garrisons g JOIN map_hexes h ON h.q=g.q AND h.r=g.r JOIN diplomacy_relations d ON d.id=g.relation_id WHERE g.relation_id=? AND h.discovered=1',[$id]);if(!$g)throw new Exception('Ezt a helyőrséget még nem ismeritek.');
   if((int)$g['last_envoy_day']===$day)throw new Exception('Ma már jártak ott a követeid, holnap küldhetsz újra.');
   $gift=post_int('gift_item');if($gift&&!in_array(val($pdo,'SELECT slug FROM items WHERE id=?',[$gift]),game_gift_slugs(),true))throw new Exception('Ajándékba csak ellátmányt vagy málhába való tárgyat küldhetsz.');
   if($wait=pay_step($pdo,'envoy:'.$id,game_envoy_csp($pdo)))return $wait;$speech=game_commander_totals($pdo)['envoy_bonus'];
   // A tört rész esély: 5,3 pont öt, és tízből háromszor hat.
   $delta=4+(int)$speech+(int)(random_int(1,10)<=round(($speech-(int)$speech)*10))+($g['trait']==='hospitable'?2:0)+(game_patron($pdo)==='seneca'?3:0)+game_bonus($pdo,'speech');$text='';
   if($gift){if(run($pdo,'UPDATE items SET qty=qty-1 WHERE id=? AND qty>0',[$gift])!==1)throw new Exception('A kiválasztott ajándék nincs a raktárban.');$delta+=6;$text=' (ajándék: 1 '.val($pdo,'SELECT name FROM items WHERE id=?',[$gift]).')';}
   game_change_relation($pdo,$id,$delta);game_count($pdo,'stat_envoy');run($pdo,'UPDATE diplomacy_relations SET last_envoy_day=? WHERE id=?',[$day,$id]);
   return 'Követeid megjárták az utat'.$text.'. Kapcsolat: +'.$delta.'.';
  });
  if($a==='treaty_sign')act($pdo,fn()=>($text=game_sign_treaty($pdo,post_int('id'),post_text('kind')))===''?['progress'=>true,'message'=>'']:$text);
  if($a==='request_fulfil')act($pdo,function()use($pdo){$ids=post_ids('soldiers');foreach($ids as $id)soldier_for_road($pdo,$id);return game_fulfil_request($pdo,post_int('id'),$ids);});
  if($a==='request_decline')act($pdo,function()use($pdo){
   $x=row($pdo,"SELECT * FROM requests WHERE id=? AND status='open'",[post_int('id')]);if(!$x)throw new Exception('Ez a kérés már nem érvényes.');
   run($pdo,"UPDATE requests SET status='declined' WHERE id=?",[$x['id']]);game_change_relation($pdo,(int)$x['relation_id'],-1);return 'Udvariasan nemet mondtál. Kapcsolat: −1.';
  });

  // ---------------------------------------------------------------- Kereskedő, betörések, karrier
  if($a==='merchant_news')act($pdo,fn()=>['news'=>game_hear_merchant($pdo,game_state_int($pdo,'day_counter')),'message'=>'']);
  if($a==='raid_tactic')act($pdo,function()use($pdo){
   $t=post_text('tactic');if(!isset(GAME_TACTICS[$t]))throw new Exception('Ismeretlen harcmodor.');run($pdo,"UPDATE raids SET tactic=? WHERE status='coming'",[$t]);game_set_state($pdo,'raid_order',$t);return 'Parancs kiadva: '.mb_strtolower(GAME_TACTICS[$t][0]).'.';
  });
  if($a==='raid_tribute')act($pdo,function()use($pdo){
   $r=game_raid_current($pdo);if(!$r)throw new Exception('Most nem közeleg támadás.');if(game_raid_is_demo($r))throw new Exception('Egyetlen portyázóval nem alkudozunk.');$gold=(int)$r['strength']*GAME_TRIBUTE;game_pay($pdo,$gold,'Váltság a barbároknak');
   run($pdo,"UPDATE raids SET status='paid',report=? WHERE id=?",[json_encode(['day'=>game_state_int($pdo,'day_counter'),'tribute'=>$gold]),$r['id']]);game_log_event($pdo,game_simulated_time($pdo),'pay',$r['tribe'].' elfogadta a váltságot (−'.game_money($gold).'), és elvonult.');return 'A támadók elvonultak. Váltság: −'.game_money($gold).'.';
  });
  // A betörők tábora: az esély bármikor lekérhető, a támadás azonnal lezajlik.
  if($a==='camp_odds'||$a==='camp_attack')act($pdo,function()use($pdo,$a){
   $ids=post_ids('soldiers');$squad=0;foreach($ids as $id)$squad=(int)soldier_for_road($pdo,$id)['squad'];
   return $a==='camp_odds'?['odds'=>game_camp_odds($pdo,$ids),'message'=>'']:game_camp_attack($pdo,$ids,$squad);
  });
  if($a==='duty_start')act($pdo,fn()=>game_duty_start($pdo,post_text('officer'),post_text('way')));
  if($a==='weapon_inherit')act($pdo,fn()=>game_weapon_inherit($pdo,post_int('weapon'),soldier_at_home($pdo,post_int('soldier_id'))));
  if($a==='digest_seen')act($pdo,function()use($pdo){game_digest_seen($pdo);return '';});
  if($a==='raid_log')act($pdo,fn()=>['list'=>game_raid_log($pdo),'message'=>'']);
  if($a==='raid_report')act($pdo,fn()=>['report'=>game_raid_log_report($pdo,post_int('id')),'message'=>'']);
  if($a==='raid_seen')act($pdo,function()use($pdo){game_set_state($pdo,'raid_seen',(string)post_int('id'));return '';});
  if($a==='build_palisade')act($pdo,function()use($pdo){
   $n=game_state_int($pdo,'palisade')+1;if($n>GAME_PALISADE['max'])throw new Exception('A palánk elérte a legmagasabb szintet.');
   $free=auth_admin_mode();if(!$free)game_require_research($pdo,'palisade',$n);game_take_materials($pdo,'build:palisade',['log'=>$free?0:GAME_PALISADE['log']*$n]);if($wait=pay_step($pdo,'build:palisade',$free?0:GAME_PALISADE['csp']*$n))return $wait;game_set_state($pdo,'palisade',(string)$n);return 'Elkészült a palánk '.$n.'. szintje.';
  });
  if($a==='build_rack')act($pdo,fn()=>($text=game_build_rack($pdo,post_text('rack')))===''?['progress'=>true,'message'=>'']:$text);
  if($a==='build_work')act($pdo,fn()=>($text=game_build_work($pdo,post_text('work'),auth_admin_mode()))===''?['progress'=>true,'message'=>'']:$text);
  if($a==='career_answer')act($pdo,fn()=>game_answer_letter($pdo,post_int('choice',-1),post_int('offer')===1));
  if($a==='career_promote')act($pdo,fn()=>($text=game_promote($pdo))===''?['progress'=>true,'message'=>'']:$text);
  if($a==='career_patron')act($pdo,fn()=>game_choose_patron($pdo,post_text('patron')));
  if($a==='diplomacy_loan')act($pdo,function()use($pdo){
   // A játékos kapja a pénzt; a visszafizetést határidőkor a game_process_loans() vonja le.
   $id=post_int('id');$accept=post_int('accept')===1;$m=row($pdo,"SELECT * FROM diplomacy_messages WHERE id=? AND kind='loan' AND status='new'",[$id]);
   if(!$m||$m['day']!=='sim-'.game_state_int($pdo,'day_counter'))throw new Exception('Ez a kölcsönajánlat már nem elérhető.');
   run($pdo,'UPDATE diplomacy_messages SET status=? WHERE id=?',[$accept?'accepted':'declined',$id]);if(!$accept)return 'A kölcsönajánlatot elutasítottad.';
   game_add_gold($pdo,(int)$m['loan_amount'],'Kapott kölcsön');game_set_state($pdo,'loan_due_'.$id,(int)$m['repay_amount'].'|'.later(game_simulated_time($pdo),24*(int)$m['repay_days']));
   return 'Megkaptad a kölcsönt: +'.game_money((int)$m['loan_amount']).'. '.(int)$m['repay_days'].' nap múlva ennyit fizetsz vissza: '.game_money((int)$m['repay_amount']).'.';
  });
  if($a==='loan_repay')act($pdo,function()use($pdo){
   foreach(game_loans($pdo) as $loan)if($loan['id']===post_int('id')){game_spend($pdo,'gold',$loan['amount'],'Nincs elég pénzed a visszafizetéshez.','Kölcsön visszafizetése');game_close_loan($pdo,$loan);return 'Kölcsön visszafizetve: −'.game_money($loan['amount']).'.';}
   throw new Exception('Ez a kölcsön már rendezve van.');
  });
  if($a==='relation_change')act($pdo,function()use($pdo){game_change_relation($pdo,post_int('id'),post_int('delta'));return 'Kapcsolat módosítva.';});

  // ---------------------------------------------------------------- Fejlesztői fül
  if($a==='save_animal')act($pdo,function()use($pdo){
   $id=post_int('id');$slug=preg_replace('/[^a-z0-9_]/','',strtolower(post_text('slug')));$name=mb_substr(post_text('name'),0,60);if($name===''||(!$id&&$slug===''))throw new Exception('Az állat neve és azonosítója kötelező.');
   $vals=[$name,max(1,min(100,post_int('attack'))),max(0,min(100,post_int('defense'))),max(0,min(100,post_int('ranged_defense'))),max(1,min(500,post_int('hp'))),max(0,min(100,post_int('agility'))),max(0,min(100,post_int('experience')))];
   if($id)run($pdo,'UPDATE animal_types SET name=?,attack=?,defense=?,ranged_defense=?,hp=?,agility=?,experience=? WHERE id=?',[...$vals,$id]);
   else{if(val($pdo,'SELECT 1 FROM animal_types WHERE slug=?',[$slug]))throw new Exception('Ilyen azonosítójú állat már van.');run($pdo,'INSERT INTO animal_types(slug,name,attack,defense,ranged_defense,hp,agility,experience) VALUES(?,?,?,?,?,?,?,?)',[$slug,...$vals]);}
   return 'Állat mentve.';
  });
  // Egy tárgy lapja: alapértékek, növekedés pluszonként és színenként, leírás és az „A kódba” kérés. Minden játékosnál azonnal érvényes.
  if($a==='save_item_sheet')act($pdo,function(){
   $slug=post_text('item');$name=(GAME_SMITH_BASES[$slug]??GAME_RINGS[$slug]??throw new Exception('Ilyen tárgy nincs.'))['tab'];
   if(post_int('reset')===1){game_items_save($slug,($note=game_item_sheet($slug)['note'])!==''?['note'=>$note]:null);return $name.': visszaálltak az eredeti értékek és a leírás. Az „A kódba” szöveg megmaradt.';}
   $data=[];$was=game_item_sheet($slug);
   foreach(['base'=>200,'plus'=>50,'color'=>50] as $part=>$max)foreach(array_keys(GAME_ITEM_STATS) as $k){
    $v=str_replace(',','.',post_text($part.'_'.$k,'0'));if($v==='')$v='0';if(!is_numeric($v)||abs((float)$v)>$max)throw new Exception(GAME_ITEM_STATS[$k].': −'.$max.' és '.$max.' közötti számot írj be.');$data[$part][$k]=round((float)$v,2);
   }
   $data+=['text'=>mb_substr(post_text('text'),0,600),'note'=>mb_substr(post_text('note'),0,2000)];
   game_items_save($slug,$data);return $name.' mentve. Az új értékek minden játékosnál élnek.';
  });
  // Barbárok: egy harcos lapja, a hadrendek próbája és egy azonnali próbabetörés.
  if($a==='save_barbarian')act($pdo,function(){
   $k=post_text('barbarian');if(post_int('reset')===1)return game_reset_barbarian($k);
   $in=[];foreach(['name','text','note','ranged',...array_keys(GAME_BARB_STATS)] as $f)$in[$f]=post_text($f);return game_save_barbarian($k,$in);
  });
  if($a==='barb_trial')act($pdo,fn()=>['trial'=>game_barbarian_trial($pdo,post_text('people')),'message'=>'']);
  if($a==='dev_raid')act($pdo,function()use($pdo){
   $t=post_text('tribe');if(!isset(GAME_RAID_TRIBES[$t]))throw new Exception('Ilyen törzs nincs.');if(game_raid_current($pdo))throw new Exception('Már közeleg egy csapat. Előbb azzal végezzetek.');
   $next=val($pdo,"SELECT v FROM game_state WHERE k='next_raid_day'");game_raid_day($pdo,game_state_int($pdo,'day_counter'),game_simulated_time($pdo),$t);if($next!==false)game_set_state($pdo,'next_raid_day',(string)$next);
   return $t.' elindult felétek. A Védelem oldalon láthatod őket.';
  });
  if($a==='dev_add_csp')act($pdo,function()use($pdo){game_set_state($pdo,'csp',(string)(game_state_int($pdo,'csp')+20));return '20 CSP hozzáadva.';});
  if($a==='dev_unlock_all')act($pdo,function()use($pdo){$open=game_unlocked($pdo);game_open_locks($pdo,$open,array_values(array_diff(array_keys(GAME_LOCKS),$open)));return 'Minden lakat kinyílt.';});
  if($a==='dev_add_soldier')act($pdo,function()use($pdo){
   $class=post_text('unit');$leader=$class==='leader';if(!$leader&&!isset(GAME_UNITS[$class]))throw new Exception('Ismeretlen csapatnem.');
   $horse=null;if($class==='Eques'){$horse=(int)(array_reverse(game_free_horses($pdo))[0]['id']??0);if(!$horse){run($pdo,'INSERT INTO horses(name,condition) VALUES(?,100)',[game_horse_name($pdo)]);$horse=(int)$pdo->lastInsertId();}}
   if(!$leader){$s=game_new_soldier($pdo,$class,0,1,0,$horse);return $s['name'].' ('.mb_strtolower($class).') a Helyőrségbe került.';}
   // Vezetőt az első olyan alakulat kap, amelynek még nincs.
   $squad=val($pdo,'SELECT squad FROM squad_names WHERE squad NOT IN (SELECT squad FROM squad_leaders) ORDER BY squad=0,squad LIMIT 1');if($squad===false)throw new Exception('Minden alakulatnak van már vezetője. Alapíts új szakaszt a Laktanyában.');
   $s=game_new_soldier($pdo,'Pedes',(int)$squad,GAME_TRAININGS['leader']['level']);game_make_leader($pdo,$s['id']);return $s['name'].' alakulatvezető lett itt: '.val($pdo,'SELECT name FROM squad_names WHERE squad=?',[$squad]).'.';
  });
  if($a==='dev_xp')act($pdo,function()use($pdo){
   // who: soldier:ID, squad:N, all vagy commander. amount: XP; 0 = pontosan egy szintlépésnyi.
   [$kind,$id]=explode(':',post_text('who'),2)+[1=>'0'];$xp=max(0,min(5000,post_int('amount')));
   if($kind==='commander'){$c=row($pdo,'SELECT level,experience FROM commander WHERE id=1');$n=$xp?:game_commander_need((int)$c['level'])-(int)$c['experience'];game_award_commander_xp($pdo,$n);return 'A parancsnok +'.$n.' XP-t kapott, most '.val($pdo,'SELECT level FROM commander WHERE id=1').'. szintű.';}
   $where=['soldier'=>'id=?','squad'=>'squad=?','all'=>'?=?'][$kind]??throw new Exception('Válassz katonát.');$q=$pdo->prepare('SELECT id,level,experience FROM soldiers WHERE '.$where);$q->execute($kind==='all'?[1,1]:[(int)$id]);$list=$q->fetchAll(PDO::FETCH_ASSOC);if(!$list)throw new Exception('Itt nincs katona.');
   $up=0;foreach($list as $s)$up+=game_award_xp($pdo,[(int)$s['id']],$xp?:(int)$s['level']*GAME_SOLDIER_XP_STEP-(int)$s['experience']);
   return count($list).' katona kapott XP-t, '.$up.' lépett szintet.';
  });
  if($a==='dev_reset_game'){
   if(post_text('confirm')!=='ALAPHELYZET')throw new Exception('Az alaphelyzethez meg kell erősíteni a szándékodat.');
   $pdo=null;$kept=player_game_reset((string)$_SESSION['auth_game_key']);out(['ok'=>true,'message'=>'A játék elölről indult. A régi mentés: data/player_backups/'.$kept]);
  }
  // Időtekerő: az óra visszaállítása után ugyanaz a számítás fut le, mintha ennyi idő valóban eltelt volna.
  if($a==='dev_time'){
   $hours=post_int('hours');if($hours<1||$hours>168)throw new Exception('Egyszerre 1 és 168 óra közötti időt lehet előre tekerni.');
   $before=game_state_int($pdo,'day_counter');game_rewind_clock($pdo,$hours);game_sync_clock($pdo);game_unlocks_refresh($pdo);game_quests_watch($pdo);
   $now=game_state_int($pdo,'day_counter');out(['ok'=>true,'day'=>$now,'message'=>'Eltelt '.($hours%24?$hours.' óra':($hours/24).' nap').'. Most: '.$now.'. nap'.($now>$before?', '.($now-$before).' napváltás volt':'').'.']);
  }
  if($a==='dev_advance_day'){
   $result=game_simulate_day($pdo,post_text('request_id'));out(['ok'=>true,'day'=>$result['day'],'duplicate'=>$result['duplicate'],'message'=>$result['duplicate']?'Ez a szimulációs nap már feldolgozásra került.':'Egy nap eltelt. Az utazások, visszatérések és kiképzések frissültek.']);
  }
  out(['error'=>'Ismeretlen művelet.'],400);
 }catch(PDOException $e){if($pdo?->inTransaction())$pdo->rollBack();error_log('[CarronGame] API-adatbázisművelet sikertelen (' . $a . '): ' . $e->getMessage());out(['error'=>'A művelet nem sikerült. Próbáld meg később.'],500);}
 catch(Throwable $e){if($pdo?->inTransaction())$pdo->rollBack();if($e instanceof Error){error_log('[CarronGame] API-hiba (' . $a . '): ' . $e->getMessage());out(['error'=>'A művelet nem sikerült. Próbáld meg később.'],500);}out(['error'=>$e->getMessage()],400);}
}
?><!doctype html><html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Carron földje</title><meta name="theme-color" content="#10171d"><meta name="csrf-token" content="<?= htmlspecialchars(auth_csrf_token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%2310171d'/%3E%3Cpath d='M16 4l10 4v8c0 6-4 10-10 12C10 26 6 22 6 16V8z' fill='%23a74834' stroke='%23e4c17b' stroke-width='2'/%3E%3C/svg%3E">
<style>
/* ================================================================
   [CSS – MEGJELENÉS]
   1. Alapok   2. Fejléc és menü   3. Helyőrség   4. Közös elemek
   5. Oldalak  6. Világtérkép      7. Kis képernyők
   Két színvilág van: a :root a sötét kő és bronz (fejléc, menü, jelenetek),
   a PERGAMEN szabály pedig az ablakok világos lapja. Mindkettő ugyanazokat
   a változóneveket állítja, ezért az elemek mindkettőn jól mutatnak.
   ================================================================ */

/* ---------------- 1. ALAPOK: a színeket itt lehet egyszerre átállítani */
:root{--gold:#ecca85;--gold-soft:#cfab70;--num:#f6dca4;--ink:#f4ead7;--muted:#cbbfa9;--bg:#1b2129;--card:#262019;--deep:#17130f;--track:#0f0d0b;--line:#8a6a3c;--line-soft:#5b482f;--good:#a5cf86;--bad:#f09a82;--mark:#ffd24a;--bronze:#a67c3f;--bronze-dark:#4a3218;--radius:6px;--sans:"Segoe UI",Arial,Helvetica,sans-serif}
/* PERGAMEN: minden ablak és kártya lapja */
.panel,.modalbox,.toast{--gold:#6e2414;--gold-soft:#84501f;--num:#6e2414;--ink:#35261a;--muted:#5d4a35;--card:#f6ebd0;--deep:#e6d4ab;--track:#b79f74;--line:#a9834d;--line-soft:#cfb482;--good:#33591f;--bad:#9b2a18;--mark:#c98a12;color:var(--ink)}
/* Sötét betétek a pergamenen belül */
.scene-text,.encounter,.side{--gold:#ffd9a0;--gold-soft:#e2b982;--num:#f6dca4;--ink:#f4ead7;--muted:#d5c6ae;--card:#2a1d17;--deep:#1a120e;--track:#0f0a08;--line:#9a6b45;--line-soft:#6b4a33;--good:#a5cf86;--bad:#f3a28b;color:var(--ink)}
*{box-sizing:border-box}
body{margin:0;background:var(--bg) url(assets/bg_landscape.svg) center bottom/cover fixed;color:var(--ink);font:15px/1.5 Georgia,"Times New Roman",serif}
h2,h3,h4{font-weight:bold;color:var(--gold);line-height:1.25;margin:0}
h2{font-size:24px}h3{font-size:18px}h4{font-size:17px}
p{margin:6px 0}
button,input,select,textarea{font:14px var(--sans)}
button{cursor:pointer;color:#f7e8c8;background:linear-gradient(#634428,#412a18);border:1px solid #b08748;border-radius:4px;padding:9px 13px;box-shadow:inset 0 1px #ffffff26,0 1px 2px #0005;transition:filter .15s}
button:hover:not(:disabled){filter:brightness(1.18)}
button:active:not(:disabled){filter:brightness(.92)}
button:disabled{opacity:.5;cursor:not-allowed;filter:grayscale(.5)}
button.primary{background:linear-gradient(#b23b26,#771f11);border-color:#e0b565;color:#fff1cf}
button.danger{background:linear-gradient(#a63420,#5e160b);border-color:#f0a070}
button.small{padding:5px 9px;font-size:13px}
:focus-visible{outline:2px solid #e8a51e;outline-offset:2px}
input,select,textarea{background:#fffaeb;color:#35261a;border:1px solid var(--line);border-radius:4px;padding:8px;max-width:100%}
label.field{display:grid;gap:5px;font:13px var(--sans);color:var(--muted);margin:9px 0}
label.field select,label.field input:not([type=checkbox]){width:100%}
.sub,small{color:var(--muted);font:13px/1.45 var(--sans)}
.good{color:var(--good)}.bad{color:var(--bad)}
.ic{width:1.25em;height:1.25em;vertical-align:-.27em;flex:none}

/* ---------------- 2. FEJLÉC ÉS MENÜ */
header{height:64px;display:flex;align-items:center;gap:14px;padding:0 18px;background:linear-gradient(#3b3630,#211d19);border-bottom:3px solid var(--bronze);box-shadow:0 1px #2b1c0c,0 4px 14px #0009;position:sticky;top:0;z-index:15}
.brand{font-size:20px;font-weight:bold;letter-spacing:2px;color:var(--gold);white-space:nowrap;text-shadow:0 2px 3px #000}
.stats{margin-left:auto;display:flex;align-items:center;gap:15px;font:14px var(--sans);color:var(--num);white-space:nowrap}
/* Kerek bronzérme az ikonnal, mellette a mennyiség */
.res{display:flex;align-items:center;padding:0;border:0;background:none;box-shadow:none;color:var(--num);font:14px var(--sans)}
.res .coin{width:38px;height:38px;flex:none;display:grid;place-items:center;border-radius:50%;background:radial-gradient(circle at 35% 28%,#6d5a44,#2a211a 72%);border:2px solid #c99a51;box-shadow:0 0 0 2px #3a2713,0 2px 5px #000a;z-index:1}
.res .coin .ic{width:23px;height:23px}
.res .val{margin-left:-7px;padding:4px 11px 4px 14px;background:#14100dcc;border:1px solid #7b5c33;border-radius:0 12px 12px 0;line-height:1.35}
.res b{font-size:15px}.res.short .val{border-color:#e0765c;background:#4a1c12;color:#ffd9cc}
.account-link{color:var(--ink);text-decoration:none;border:1px solid var(--line);border-radius:4px;padding:6px 11px}
.account-link:hover{background:#4a3a28}
.admin-toggle{display:flex;align-items:center;gap:8px;padding:6px 10px;background:#17130f;border:1px solid #806944;border-radius:6px;color:#f0d7a4;font:13px var(--sans);white-space:nowrap}
.admin-toggle input{width:17px;height:17px;accent-color:#b23b26}
nav{position:fixed;left:0;top:64px;bottom:0;width:190px;display:flex;flex-direction:column;gap:9px;padding:20px 12px;background:linear-gradient(90deg,#2a2520f2,#1c1815f2);border-right:3px solid var(--bronze);z-index:14;overflow-y:auto}
nav button{position:relative;display:flex;align-items:center;gap:10px;text-align:left;padding:6px 10px 6px 6px;font-size:15px;background:linear-gradient(90deg,#4d3a27,#2b2118);border-color:#7b5c33;border-radius:21px 5px 5px 21px}
nav button svg{width:34px;height:34px;padding:7px;flex:none;border-radius:50%;background:radial-gradient(circle at 35% 28%,#6d5a44,#2a211a 72%);border:2px solid #c99a51;fill:none;stroke:#f3d89e;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
nav button.active{background:linear-gradient(90deg,#a63420,#6b1c0f);border-color:#e0b565;color:#fff1cf}
nav button i{position:absolute;right:8px;min-width:20px;padding:0 5px;border-radius:10px;background:#e8a51e;color:#3a2600;font:bold 12px/20px var(--sans);text-align:center}
main{max-width:1500px;margin-left:190px;padding:18px}
/* Csíkos munka: minden rekesz egy CSP */
.steps{display:flex;gap:2px;height:13px;margin:7px 0 6px;padding:2px;background:var(--track);border:1px solid var(--line);border-radius:4px}.steps i{flex:1;border-radius:2px;background:#0000001f}.steps i.on{background:linear-gradient(#ffd76a,#d9961f)}
.step-job .sub{margin:0}.step-job button{width:100%}.step-job.compact button{width:auto}
.heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
.heading h2{font-size:21px;padding:7px 26px;color:#ffeccb;background:linear-gradient(#9b3220,#661a0e);border:2px solid #c99a51;box-shadow:inset 0 0 0 1px #3a1208,0 3px 9px #0008;clip-path:none;border-radius:3px;text-shadow:0 1px 2px #0009}
.heading .sub{padding:5px 13px;color:#f4e4c1;background:#1b150fcc;border:1px solid #7b5c33;border-radius:12px}

.res[hidden]{display:none}.res.raid .val{background:#6d1509;border-color:#ff9678;color:#ffe9e0}.res.raid .coin{border-color:#ff9678;background:radial-gradient(circle at 35% 28%,#b8371f,#3b0c05 72%)}

/* ---------------- 3. HELYŐRSÉG */
.camp-layout{display:grid;grid-template-columns:minmax(0,1fr) 284px;gap:14px;align-items:start}
.camp-wrap{position:relative;line-height:0;padding:0;background:radial-gradient(ellipse at center,#55663c,#34452c 70%,#22301f);border:3px solid var(--bronze);border-radius:var(--radius);box-shadow:0 0 0 2px #2b1c0c,0 8px 24px #0009}
.camp-bg{width:100%;height:auto;display:block}
.hotspot{position:absolute;border:0;background:transparent;box-shadow:none;padding:0;line-height:1;transition:.16s}
.hotspot img{display:block;pointer-events:none;width:100%;height:auto;filter:drop-shadow(0 3px 4px #0009)}
.hotspot span{position:absolute;top:calc(100% - 6px);left:50%;transform:translateX(-50%);white-space:nowrap;font:bold clamp(8.5px,1.2cqw,12px)/1.1 var(--sans);color:#3a2413;background:linear-gradient(#f8edd2,#dfc894);border:1px solid #7a5526;padding:.25em .6em;border-radius:3px;box-shadow:0 2px 4px #0007}
.camp-wrap .camp-fort{position:absolute;height:auto;pointer-events:none}.racks{grid-template-columns:repeat(auto-fill,minmax(min(210px,100%),1fr))}@media(max-width:520px){.grid.racks{grid-template-columns:1fr 1fr;gap:8px}.racks .card{padding:9px}.racks .building-art,.racks .building-art img{height:90px}}.camp-wrap .camp-tower{position:absolute;height:auto;pointer-events:none;filter:drop-shadow(0 2px 2px #0006)}.hotspot.spot-command{z-index:2}.hotspot.spot-defence img{filter:none}.hotspot.spot-defence span{left:calc(100% - 4px);top:34%;transform:none}.camp-wrap{container-type:inline-size}.hotspot span small{display:block;margin-top:1px;font:.88em/1.1 var(--sans);text-align:center;color:#7c2f1a}
.hotspot i{position:absolute;top:-4px;right:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:10px;background:#a63420;border:1px solid #f0c18c;color:#fff;font:bold 12px/18px var(--sans);text-align:center}
.hotspot:hover,.hotspot:focus-visible{filter:drop-shadow(0 0 8px #ffe08a)!important;transform:scale(1.06);z-index:3}
/* [ÉPÜLETEK POZÍCIÓJA – EZEKET A SZÁZALÉKOKAT MÓDOSÍTSD!]
   left = balról mért hely, top = fentről mért hely, width = szélesség, height = magasság,
   mind a tábor hátterének arányában. A háttéren kerettel jelölt telkekhez igazodnak,
   és minden képernyőméreten arányosan működnek. */
.extra-tent{position:absolute;padding:0;border:0;background:none;box-shadow:none;line-height:1;transition:.16s;filter:drop-shadow(0 3px 4px #0009)}.extra-tent img{display:block;width:100%;height:auto;pointer-events:none}.extra-tent:hover,.extra-tent:focus-visible{filter:drop-shadow(0 0 8px #ffe08a);transform:scale(1.06)}
/* Védművek: balra a tábor körül, jobbra az ostromgépek oszlopa */
.works{display:grid;grid-template-columns:minmax(0,3fr) minmax(230px,1fr);gap:18px;margin-top:16px;align-items:start}.works .grid{margin-top:9px;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr))}.siege{padding:13px;background:var(--deep);border:1px solid var(--line);border-radius:6px}.siege .card{margin-top:9px}
/* Kovácsműhely */
/* Hadjárattérkép */
.empire{position:relative;margin-top:12px;border:2px solid var(--bronze);border-radius:6px;overflow:auto hidden;background:#24566c;line-height:0}.empire>div{position:relative}.empire canvas{width:100%;height:auto;display:block}.pin{position:absolute;transform:translate(-50%,-50%);width:30px;height:30px;padding:0;display:grid;place-items:center;border-radius:50%;font:bold 14px/1 var(--sans);color:#fff;background:linear-gradient(#7fb24a,#41701f);border:2px solid #fff3c4;box-shadow:0 2px 5px #000a}.pin span{position:absolute;top:29px;left:50%;transform:translateX(-50%);white-space:nowrap;padding:1px 6px;font:bold 11px/15px var(--sans);color:#3a2413;background:#f8edd2e0;border-radius:3px}.pin.up span{top:auto;bottom:29px}.pin.right span,.pin.left span{top:5px;transform:none;left:30px}.pin.left span{left:auto;right:30px}.pin.off{background:linear-gradient(#8b7a63,#54483a);border-color:#d8c49a}.pin .ic{width:16px;height:16px}.pin.home{background:linear-gradient(#a63420,#6e1d10);cursor:default}.province-card.off{background:#dccba0}.province-card h3 em{font-style:normal;color:var(--muted)}
/* Diplomáciai tábla: a seregtábla sorai városokkal */
.dip-tools{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;margin-top:12px}.dip-tools input{flex:1 1 170px;max-width:260px}.man.town{background:linear-gradient(#e0cf9d,#a88a52);height:92px}.man.town>img,.man.town>svg{position:absolute;left:50%;top:20px;transform:translateX(-50%);width:52px;height:44px;object-fit:contain}.man.town>em.minus{color:#ffb3a1}.man.town>i{color:#fff3c4}.army-row.friend{background:linear-gradient(100deg,#3f6b2a,#25401a)}.army-row.foe{background:linear-gradient(100deg,#6e1d10,#38100a)}.army-row.calm{background:linear-gradient(100deg,#6b5636,#3e301d)}.army-row .army-men.towns{grid-template-columns:repeat(auto-fill,minmax(92px,1fr))}.man.town{width:100%}.sheet-cols{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.35fr);gap:20px}
.letter.offer{border-color:#c98a12;box-shadow:0 0 0 2px #f0cf7a}
.status-list{display:grid;gap:8px;margin:10px 0 0;font:13px/1.4 var(--sans)}
.status-list>div{display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid var(--line-soft);padding-bottom:7px}
.status-list span{color:var(--muted)}.status-list b{text-align:right;color:var(--ink)}.status-list b.good{color:var(--good)}.status-list b.bad{color:var(--bad)}
.todo{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:7px}
.todo button{width:100%;text-align:left;font-size:13px;line-height:1.35}
.events{list-style:none;margin:8px 0 0;padding:0;max-height:330px;overflow:auto}
.events li{padding:8px 0 8px 11px;border-left:3px solid var(--line);margin-bottom:7px;font:13px/1.4 var(--sans)}
.events li.warning{border-color:#b8371f}.events li.home,.events li.pay{border-color:#5b8a3c}.events li.map,.events li.campaign{border-color:#3f7690}.events li.quest{border-color:#c98a12}
.events time{display:block;color:var(--muted);font-size:12px}
.stack{display:grid;gap:18px}

/* ---------------- 4. KÖZÖS ELEMEK */
/* Az ablak: pergamen bronz keretben, sötét szegéllyel */
.panel,.modalbox{background:radial-gradient(circle at 12% 8%,#fff6dc66,transparent 40%),radial-gradient(circle at 92% 96%,#b98f4d44,transparent 45%),linear-gradient(160deg,#f1e2bf,#e4cf9f);border:3px solid var(--bronze);border-radius:var(--radius);padding:18px;box-shadow:0 0 0 2px #2b1c0c,inset 0 0 0 1px #6b4a22,inset 0 0 26px #8a642f55,0 8px 24px #0009}
.card{background:var(--card);border:1px solid var(--line);border-radius:5px;padding:14px;box-shadow:inset 0 0 0 1px #fff8,0 1px 3px #5a3d1a40}
.encounter .card{box-shadow:none}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(250px,100%),1fr));gap:13px;margin-top:15px}
.eyebrow{font:bold 12px var(--sans);letter-spacing:1.3px;color:var(--gold-soft);margin-bottom:3px}
.btnrow{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.title-row{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.back{margin-top:16px}
.notice{padding:14px;border:1px solid var(--line);border-radius:5px;background:var(--card)}
.storybeat{margin:14px 0;padding:14px 16px;background:var(--deep);border-left:4px solid #a63420;line-height:1.6}
.bar{height:9px;background:var(--track);border-radius:6px;overflow:hidden;box-shadow:inset 0 1px 2px #0006}
.bar i{display:block;height:100%;background:linear-gradient(#e9b44c,#a8701c)}
.bar.low i{background:linear-gradient(#d9583c,#8f2412)}
.count-badge{min-width:76px;padding:8px 12px;border:2px solid #c99a51;border-radius:5px;text-align:center;color:#f6dca4;font-size:21px;line-height:1.2;background:linear-gradient(#4d3a27,#2b2118);box-shadow:0 2px 5px #0005}
.count-badge small{display:block;font-size:12px;color:#d8c5a0}.count-badge.bad{color:#ffb8a4;border-color:#d9583c}
.tabs{display:flex;gap:5px;flex-wrap:wrap;margin:15px 0;border-bottom:3px solid var(--bronze)}
.tabs button{color:var(--ink);background:linear-gradient(#e2cd9d,#cdb27a);border:1px solid var(--line);border-bottom:0;border-radius:6px 6px 0 0;box-shadow:none}
.tabs button.selected{background:linear-gradient(#b23b26,#771f11);color:#fff1cf;border-color:#c99a51}
.modal[hidden]{display:none}
.modal{position:fixed;inset:0;background:#0b0806c4;z-index:30;display:grid;place-items:center;padding:16px}
.modalbox{width:min(500px,100%);max-height:88vh;overflow:auto;padding:20px}.ask{text-align:center}.ask h2{margin:4px 0 8px}.ask .btnrow{justify-content:center;margin-top:18px}
/* Választható lapok: gombok kártya formában */
.choice,.pick,.devitem{color:var(--ink);background:var(--card);border:1px solid var(--line);box-shadow:inset 0 0 0 1px #fff8,0 1px 3px #5a3d1a40}
.choice{width:100%;display:flex;align-items:center;gap:12px;margin:7px 0;text-align:left}
.choice img{width:44px;height:44px;object-fit:contain}.choice span{flex:1}.choice small{display:block}
#toasts{position:fixed;right:18px;bottom:18px;display:grid;gap:8px;z-index:40;max-width:min(400px,calc(100vw - 36px))}
.toast{background:linear-gradient(160deg,#f6ebd0,#e4cf9f);border:2px solid var(--bronze);border-left:7px solid #5b8a3c;padding:12px 16px;border-radius:5px;box-shadow:0 0 0 1px #2b1c0c,0 6px 20px #000a;font:14px/1.4 var(--sans)}
.toast.error{border-left-color:#b8371f}
/* Hozzávalók: ami megvan, zöld; ami hiányzik, piros */
.needs{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0}
.need{display:inline-flex;align-items:center;gap:5px;padding:3px 8px 3px 4px;font:13px var(--sans);background:var(--deep);border:1px solid var(--line-soft);border-radius:4px}
.need img{width:26px;height:26px;object-fit:contain}.need.ok{border-color:#6d9152;color:var(--good)}.need.missing{border-color:#c46a54;color:var(--bad)}

/* ---------------- 5. OLDALAK */
/* Parancsnoki sátor */
.character-shell{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,.9fr);gap:18px;align-items:start}
.character-portrait{display:flex;align-items:center;gap:17px;padding-bottom:4px}
.portrait-medallion{width:72px;height:72px;border-radius:50%;display:grid;place-items:center;flex:none;border:3px double #e0b565;background:radial-gradient(circle at 35% 25%,#a63420,#4a120a 75%);color:#ffe3ab;font:bold 24px Georgia;box-shadow:0 0 0 2px #4a3218,0 3px 6px #0006}
.attribute-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(240px,100%),1fr));gap:10px}
.attribute-card{padding:13px;background:var(--card);border:1px solid var(--line);border-radius:5px;display:grid;gap:7px}
.attribute-card .title-row b{color:var(--num);font-size:20px}.attribute-card input{width:76px;text-align:center}
.effect{color:var(--gold-soft)}
.commander-figure{display:block;width:170px;height:250px;margin:4px auto 14px}
.relic{display:flex;gap:12px;align-items:center;padding:11px;margin:8px 0;background:var(--card);border:1px solid var(--line);border-radius:5px}
.relic>i{font-style:normal;color:#c98a12;font-size:24px}
/* Laktanya */
.soldier{padding:12px;margin-top:11px;background:var(--card);border:1px solid var(--line);border-radius:5px;box-shadow:inset 0 0 0 1px #fff8,0 1px 3px #5a3d1a40}
.soldier[draggable=true]{cursor:grab}
.soldier-top{display:flex;justify-content:space-between;gap:10px;margin-bottom:7px}
.power{text-align:center;color:var(--num);font-size:20px;font-weight:bold;line-height:1.1}.power small{display:block;font-size:12px;font-weight:normal}
.level-line{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:8px;margin:7px 0;font:12px var(--sans);color:var(--muted)}
.statline{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3px 14px;padding:8px 10px;background:var(--deep);border-radius:5px;font:13px var(--sans)}
.statline span{display:flex;align-items:center;gap:5px;min-height:24px;color:var(--muted)}.statline b{margin-left:auto;color:var(--num);white-space:nowrap}.statline em{font-style:normal;font-weight:bold;font-size:12px;color:var(--good)}.statline em.bad{color:var(--bad)}.statline .ic{width:16px;height:16px}
.plus{flex:none;padding:0;width:24px;height:24px;line-height:1;border-radius:50%;background:linear-gradient(#7fa24f,#476b26);border-color:#36521c}
.morale-row{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:9px;margin:9px 0;font:13px var(--sans);color:var(--muted)}
.morale-track{height:9px;position:relative;background:var(--track);border-radius:6px;overflow:hidden}
.morale-track i{display:block;height:100%}.morale-track::after{content:"";position:absolute;left:50%;top:0;height:100%;border-left:2px solid #fff3d4bb}
.gearline{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.slot{display:inline-flex;align-items:center;gap:5px;padding:3px 3px 3px 6px;border:1px solid var(--line-soft);border-radius:4px;background:var(--deep);font:13px var(--sans)}
.slot img{width:24px;height:24px;object-fit:contain}.slot button{padding:2px 8px;border-color:transparent;background:transparent;box-shadow:none;color:var(--ink)}
/* Raktár, istálló, gyakorlótér, épületek */
.item-card{display:flex;gap:13px}.item-card.empty .item-image{opacity:.45}
.item-image{width:80px;height:80px;flex:none;background:radial-gradient(circle,#fff8e2,#dcc592);border:2px solid var(--bronze);border-radius:5px;display:grid;place-items:center}
.item-image img{width:90%;height:90%;object-fit:contain}
.item-body{flex:1;min-width:0;display:grid;gap:4px;align-content:start}.item-body>b{color:var(--gold);font-size:16px}
.item-body .btnrow{margin-top:5px;gap:6px}.item-body button.small{padding:5px 7px}
.horse-card{display:flex;gap:15px}
.horse-art,.pick-icon{display:grid;place-items:center;flex:none;line-height:1;color:#ffe3ab;background:radial-gradient(circle at 35% 28%,#8a6236,#3a2413 75%);border:2px solid #c99a51;border-radius:50%}
.horse-art{width:80px;height:80px;font-size:48px}.pick-icon{width:56px;height:56px;font-size:35px}
.pill{display:inline-block;padding:3px 9px;border:1px solid var(--line);border-radius:12px;color:var(--muted);background:var(--deep);font:12px var(--sans)}.pill.ok{border-color:#6d9152;color:var(--good)}
.pill.lead{background:linear-gradient(#e9b44c,#b97d1c);border-color:#7a4f10;color:#3a2200;font-weight:bold}
.training-hero{display:flex;align-items:center;gap:20px;padding-bottom:16px;border-bottom:1px solid var(--line)}
.hero-extra{display:flex;flex-wrap:wrap;gap:10px 34px;margin-top:12px}.hero-extra>div{width:230px}.hero-extra b{font:bold 14px var(--sans)}.hero-extra p{margin:2px 0}
.training-hero img{width:200px;height:130px;object-fit:contain;filter:drop-shadow(0 4px 5px #0005)}
.drill{display:grid;gap:7px;align-content:space-between}.drill.off{opacity:.6}
.building-art{height:130px;display:grid;place-items:center}.building-art img{max-width:100%;height:130px;object-fit:contain;filter:drop-shadow(0 4px 5px #0005)}.locked .building-art img{filter:grayscale(1) opacity(.5)}
/* Felderítőút */
.trail{display:grid;grid-template-columns:repeat(var(--n,10),1fr);gap:4px;margin:14px 0 6px}
.trail i{height:12px;border-radius:3px;background:var(--track);border:1px solid var(--line)}.trail i.done{background:linear-gradient(#e9b44c,#a8701c);border-color:#7a4f10}
.odds{display:grid;grid-template-columns:auto 1fr auto;gap:10px;align-items:center;font:13px var(--sans);margin:10px 0}
/* Laktanya: alakulatkártyák és a megnyitott alakulatok */
.squad-open.drop{box-shadow:0 0 0 3px #5b8a3c}
.tile-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}.tile-stats div{padding:8px 3px;text-align:center;background:var(--deep);border-radius:4px}.tile-stats b{display:block;font-size:21px;line-height:1.15;color:var(--num)}.tile-stats small{font-size:11px}
.squad-pair{display:grid;gap:18px;margin-top:18px}.squad-pair.two{grid-template-columns:repeat(2,minmax(0,1fr))}
.soldier-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(265px,100%),1fr));gap:12px;margin-top:13px}.soldier-grid .soldier{margin:0}
.soldier.away{opacity:.78}.soldier.leads{background:linear-gradient(160deg,#fff3cc,#f3dfae)}.duty{margin:7px 0;font:13px var(--sans);color:var(--gold-soft)}.duty.bad{color:var(--bad)}.move{margin-left:auto}
.leader-line{display:flex;align-items:center;gap:7px;flex-wrap:wrap;font:13px var(--sans);color:var(--muted)}
.linkish{padding:0;border:0;background:none;box-shadow:none;color:var(--gold);text-decoration:underline;font-size:13px}
.pack{margin-top:12px;padding:10px 12px;background:var(--deep);border:1px solid var(--line-soft);border-radius:5px}
.loadline{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:9px;margin:0 0 9px;font:13px var(--sans);color:var(--muted)}.loadline .bad{grid-column:1/-1}.mount{display:flex;align-items:center;gap:8px;margin:0 0 9px;padding:4px 9px;font:13px var(--sans);background:#e9d3a0;border:1px solid var(--line);border-radius:4px}.mount>span{font-size:21px;line-height:1}.slot em{font:bold 13px var(--sans)}
.perks{list-style:none;margin:4px 0 10px;padding:0;display:grid;gap:5px;font:13px/1.4 var(--sans)}.perks li{display:grid;grid-template-columns:26px 1fr;gap:8px;align-items:start;color:var(--muted)}.perks i{font:bold 12px/22px var(--sans);text-align:center;height:22px;border-radius:50%;width:22px;background:var(--deep);border:1px solid var(--line)}.perks .on{color:var(--ink)}.perks .on i{background:#5b8a3c;border-color:#36521c;color:#fff}
.fit,.fit-good,.fit-bad{font-style:italic}.fit-good{color:#9fd06a}.fit-bad{color:#f0a08a}.panel>.tactics .fit-good{color:#3f6d1f}.panel>.tactics .fit-bad{color:#a8391f}.arts{display:block;margin-top:3px;color:#dcc08c}
.deeds.vs-table td:last-child{font-weight:normal;color:inherit}.deeds.vs-table td.good{color:#3f6d1f}.deeds.vs-table td.bad{color:#a8391f}.duel{font:italic 12.5px var(--sans);margin-left:8px}
.tactic:disabled{opacity:.62;filter:grayscale(.5)}.tactic em{font:italic 13px Georgia;opacity:.85}
.altar{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:12px 0 18px;padding:14px;background:linear-gradient(#5d1c12,#3a100a);border:2px solid #c99a51;border-radius:6px}.altar>*{min-height:112px;padding:9px 6px;display:grid;gap:3px;align-content:center;justify-items:center;text-align:center;font:13px/1.3 var(--sans);color:#f4d9ae;background:#0003;border:1px dashed #b98f4d88;border-radius:4px}.altar button{border:1px solid #e8c46a;background:#0004}.altar i{font:normal 27px/1 Georgia;color:#ffd24a}.altar b{color:#ffe9b8}
.relic.off{opacity:.62}.relic>div{flex:1;min-width:0}
.pack-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:7px}
.pack-item{display:flex;align-items:center;gap:6px;padding:4px 7px;background:var(--card);border:1px solid var(--line-soft);border-radius:4px;font:13px var(--sans)}.pack-item img{width:30px;height:30px;object-fit:contain}.pack-item button{width:26px;height:26px;padding:0}.pack-item small{display:block;font-size:11px}
/* Zsold */
.paybar{display:grid;grid-template-columns:1fr auto;gap:6px 18px;align-items:center;margin-top:14px;padding:12px 15px;background:var(--deep);border:1px solid var(--line);border-left:6px solid #5b8a3c;border-radius:5px;font:14px var(--sans)}
.paybar.short{border-left-color:#b8371f}.paybar small{display:block}.paybar>small{grid-column:1/-1}.paybar small.good{color:var(--good)}.paybar small.bad{color:var(--bad)}.payday{min-width:150px;text-align:right}.payday b{color:var(--gold)}.payday .bar{margin-top:5px}
.camp-side .paybar{grid-template-columns:1fr}.camp-side .payday{text-align:left}
/* Címke a távol lévő katonán, megnyitott szakasz, útközbeni történetek, életút */
.soldier.away{opacity:1;background:#e3d3af}.soldier.away>:not(.soldier-top){opacity:.62}.soldier-top>div:first-child{min-width:0}
.stamp{flex:none;align-self:center;margin:2px auto;padding:4px 9px;transform:rotate(-7deg);text-align:center;font:13px/1.15 var(--sans);color:#8c2413;border:2px solid;border-radius:3px;background:#fff4d8;box-shadow:0 2px 5px #5a3d1a55}.stamp b{display:block;text-transform:uppercase;letter-spacing:.6px}.stamp small{color:inherit;font-size:11px}.stamp.work{color:#4c5f1d}.stamp.home{color:#2c5470}.stamp.hurt{color:#fff;background:#a5301b;border-color:#6d1509}
.squad-banner{position:sticky;top:64px;z-index:5;display:flex;justify-content:space-between;align-items:center;gap:12px;margin:-4px 0 14px;padding:11px 16px;color:#fff1d6;background:linear-gradient(100deg,#8f2a18,#5e170b);border:2px solid #d9a24a;border-radius:5px;box-shadow:0 4px 10px #3a1a0a77}.squad-banner.garrison{background:linear-gradient(100deg,#3f6380,#243c50)}.squad-banner h2{margin:0;font-size:26px;color:#ffe9b8}.squad-banner .eyebrow,.squad-banner small{color:#f4d9ae}
.moment{margin:14px 0;padding:14px 16px;background:var(--card);border:1px solid var(--line);border-left:6px solid #8a7a60;border-radius:5px}.moment p{margin:4px 0}.moment.find{border-left-color:#5b8a3c}.moment.letter{border-left-color:#3f7690}.moment.dig{border-left-color:#e8a51e;background:#fff3cc}.moment .gain{font:bold 15px var(--sans);color:var(--good)}.moment blockquote{margin:10px 0;padding:10px 13px;background:var(--deep);border-radius:4px}.moment .claim{margin-top:8px}
.family{display:flex;flex-wrap:wrap;gap:8px}.family span{flex:1 1 150px;padding:9px 12px;background:var(--deep);border:1px solid var(--line);border-radius:5px;font:14px var(--sans)}.family small{display:block}
.life{margin:12px 0;padding:0 0 0 18px;list-style:none;border-left:3px solid #c99a51}.life li{display:block;position:relative;margin-bottom:12px;line-height:1.4}.life li::before{content:'';position:absolute;left:-27px;top:4px;width:11px;height:11px;border-radius:50%;background:#a63420;border:2px solid #fff3cc}.life li.family::before,.life li.birth::before{background:#5b8a3c}.life li.patron::before,.life li.letter::before{background:#3f7690}.life li.place::before{background:#e8a51e}.life small{display:block}
/* Kereskedő, betörések, karrier, katonasorsok */
.merchant{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:12px 0 0;padding:11px 13px;background:var(--deep);border:1px solid var(--line);border-left:6px solid #8a7a60;border-radius:5px;font:14px var(--sans)}.merchant.here{border-left-color:#e8a51e}.merchant-text{flex:1;min-width:170px}.merchant-text b,.merchant-text small{display:block}.camp-side .merchant{margin:0}
.tactics{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px;margin-top:14px}.tactic{display:grid;gap:4px;align-content:start;padding:13px;text-align:left;background:#15110fb0;border:2px solid #7b563c;color:var(--ink)}.tactic.on{border-color:#e8a51e;background:#4a2a12}.tactic b{font-size:16px}.tactic .odds{grid-template-columns:1fr auto;margin:4px 0}.tactic .good{color:#a5cf86}.tactic .bad{color:#f3a28b}
/* A védelmi parancs a pergamenen is olvasható, nem csak a sötét betörés-kártyán. */
.panel>.tactics .tactic{color:var(--ink);background:#fff9e8;border-color:var(--line)}.panel>.tactics .tactic.on{background:#ffeebc;border-color:#a8391f}
.fate{display:flex;flex-wrap:wrap;gap:4px;margin:6px 0}.pill.medal{background:linear-gradient(#ffe08a,#d9a02b);border-color:#7a4f10;color:#3a2200}.pill.hurt{border-color:#c46a54;color:var(--bad)}
.portrait-medallion.mini{width:38px;height:38px;font-size:13px}.commander-line{display:flex;align-items:center;gap:10px;margin-bottom:8px;font:14px var(--sans)}.commander-line>div{flex:1;min-width:0}.commander-line small{display:block}.treaty-pills{display:flex;flex-wrap:wrap;gap:4px}
.request{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:9px;padding:12px;background:var(--card);border:1px solid var(--line);border-radius:5px}.request>div:first-child{flex:1;min-width:210px}.request.open{border-left:6px solid #e8a51e}.request p{margin:3px 0}.request .btnrow{margin:0}
.treaty{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:8px;padding:10px 12px;background:var(--card);border:1px solid var(--line);border-radius:5px;font:14px var(--sans)}.treaty.on{border-color:#6d9152}.treaty>div:first-child{flex:1}.treaty small{display:block}.treaty>:last-child{flex:none}
.aid-list{max-height:46vh;overflow:auto}.choice.picked{border-color:#e8a51e;background:#fff3cc}
.rank-card{border:2px solid #c99a51}.letter{margin-top:12px;border-left:6px solid #a63420}.card.chosen{border:2px solid #e8a51e;background:#fff3cc}.ranks{margin:8px 0;padding-left:24px;font:14px/1.45 var(--sans)}.ranks li{margin-bottom:8px;color:var(--muted)}.ranks .now{color:var(--ink)}.ranks .now b{color:var(--gold)}.ranks .past b::after{content:' ✓';color:var(--good)}
.news.one{grid-template-columns:1fr}.news article.found{border-top:5px solid #e8a51e;background:#fff3cc}.news article.tip{border-top:5px solid #3f7690}.news article.chatter{border-top:5px solid #8a7a60}.seasons .now td{background:#fff3cc;font-weight:bold}
/* Erdő és hegy */
.big{padding:13px 24px;font-size:16px}
.scene{position:relative;min-height:230px;border-radius:4px;overflow:hidden;border:2px solid var(--bronze);display:flex;align-items:flex-end}.scene-art{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:bottom}.scene-text{position:relative;width:100%;padding:60px 22px 16px;background:linear-gradient(transparent,#0b0f0d99 45%,#0b0f0dd9)}.scene-text p{max-width:720px;margin:5px 0 0}.scene-text h2{font-size:28px}
.step-title{display:flex;align-items:center;gap:10px;margin:22px 0 11px}.step-title i{width:29px;height:29px;display:grid;place-items:center;border-radius:50%;background:linear-gradient(#b23b26,#771f11);border:2px solid #c99a51;font:bold 14px var(--sans);color:#fff0c8}
.pick-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(270px,100%),1fr));gap:12px}
.pick{display:grid;gap:9px;padding:15px;text-align:left;border:2px solid var(--line);border-radius:5px}.pick.picked{border-color:#e8a51e;background:#fff3cc;box-shadow:0 0 0 2px #e8a51e66}.pick b{font:bold 18px Georgia;color:var(--gold)}.pick-top{display:flex;justify-content:space-between;gap:10px}.pick em{font:bold 22px/1 Georgia;color:var(--num);text-align:center}.pick em small{display:block;font-size:11px;margin-top:3px}
.pick.horse{grid-template-columns:auto 1fr;align-items:center;gap:14px}.pick.horse small{display:block}
.soldier-dots{display:flex;flex-wrap:wrap;gap:4px}.soldier-dots i{width:25px;height:25px;display:grid;place-items:center;border-radius:4px;font:normal 14px var(--sans);background:#7d2a1a;color:#ffe3c4;border:1px solid #4a120a}.soldier-dots i.ranged{background:#3d6448;border-color:#213a29;color:#e2f5e0}
.depart{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-top:20px;padding:15px 18px;background:var(--deep);border:1px solid var(--line);border-radius:5px}.depart b{color:var(--gold);font-size:18px}.depart small{display:block}
.forest-panel{max-width:1040px}.encounter{margin:15px 0;padding:20px;background:radial-gradient(circle at 75% 20%,#6b2c1e,#261510 75%);border:2px solid #c0613e;border-radius:5px}.encounter h2{margin-bottom:14px}
.versus{display:grid;grid-template-columns:minmax(200px,260px) auto auto;gap:20px;align-items:center;justify-content:center}.side{padding:14px;background:#15110fb0;border:1px solid #7b563c;border-radius:5px}.side.foes{max-width:530px;display:flex;flex-wrap:wrap;gap:10px;justify-content:center}.warband{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin:14px 0}.foeman{width:148px;padding:9px;text-align:center;font:12.5px/1.4 var(--sans);color:#f3e3c3;background:#2a1d17;border:1px solid #7b563c;border-radius:5px}.foeman img{display:block;width:100%;height:128px;object-fit:contain;filter:drop-shadow(0 4px 6px #000a)}.foeman b{display:block;margin:5px 0 2px;color:#ffd98a}.foeman small{display:block;color:#dcc6a0}.foeman.chief{border-color:#e0a23c}.foeman.gone img{opacity:.6;filter:grayscale(1)}.foeman .bad{color:#ff9c86}.warband.small .foeman{width:92px;padding:6px;font-size:11.5px}.warband.small .foeman img{height:72px}.people{display:flex;align-items:center;gap:8px;margin:8px 0}.people img{width:34px;height:46px;object-fit:contain;margin-right:-6px}.people span{font:13px var(--sans)}.vs{font:bold 34px Georgia;color:#ffb37a;text-shadow:0 0 14px #e0552a}
.fighter{font:13px var(--sans);padding:5px 0}.fighter small{display:block}.foes .fighter{width:150px;padding:10px;text-align:center;background:#2a1d17;border:1px solid #7b563c;border-radius:5px}.foes .bar{margin:5px 0 3px}.foes img{display:block;width:96px;height:96px;margin:0 auto;object-fit:contain;filter:drop-shadow(0 4px 6px #000a)}
.encounter-actions{display:flex;flex-wrap:wrap;gap:11px;align-items:stretch;margin-top:14px}.encounter-actions small{display:block;color:inherit}
summary{cursor:pointer;color:var(--gold-soft);font:14px var(--sans);padding:6px 0}.battle-report details{border-top:1px solid var(--line-soft)}.battle-report summary span{float:right;color:var(--muted);font-size:12px}.battle-report ul,.rules-list{margin:4px 0 9px;padding-left:18px;font:13px/1.55 var(--sans)}.rules-list li{margin-bottom:6px}.battle-report h3{margin-top:15px}.battle-report.win h2{color:var(--good)}.battle-report.loss h2{color:var(--bad)}
.deeds{width:100%;margin-top:8px;border-collapse:collapse;font:13px var(--sans)}.deeds th,.deeds td{padding:4px 5px;text-align:right;border-bottom:1px solid var(--line-soft)}.deeds th{font-weight:normal;color:var(--muted);font-size:12px}.deeds th:first-child,.deeds td:first-child{text-align:left}.deeds td:last-child{font-weight:bold;color:var(--good)}
/* Kiképzés, kórház */
.trainee-row{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between}.trainee-row .field{flex:1;min-width:200px;max-width:430px}.trainee{display:flex;align-items:center;gap:12px}.trainee b,.trainee small{display:block}.trainee b{color:var(--gold);font-size:17px}.portrait-medallion.small{width:52px;height:52px;font-size:17px}
.recruit-done{border:2px solid #e8a51e}.patient.serious{border-color:#b8371f}
/* Diplomácia, hadjáratok, hírek */
.diplomacy-row{display:grid;grid-template-columns:minmax(200px,1fr) minmax(160px,.8fr) minmax(280px,1.7fr);align-items:center;gap:18px;padding:14px;background:var(--card);border:1px solid var(--line);border-radius:5px;margin-top:10px}
.neighbor{display:flex;align-items:center;gap:12px}.neighbor img{width:70px;object-fit:contain}
.relation{display:grid;gap:6px;font:13px var(--sans)}
.relation-bar{height:10px;border-radius:8px;position:relative;background:linear-gradient(90deg,#b04a34,#c9b06a 50%,#4f8a4c);border:1px solid #7a5526}
.relation-bar i{position:absolute;top:-4px;width:4px;height:16px;margin-left:-2px;background:#fff;box-shadow:0 0 3px #000}
.message{background:var(--deep);padding:12px;border-left:3px solid #a63420;border-radius:0 4px 4px 0}.message+.message{margin-top:7px}.message p{margin:4px 0}.message.found{border-left:6px solid #e8a51e;background:#fff3cc}.message.tip{border-left-color:#3f7690}
.campaign-row{display:grid;grid-template-columns:minmax(150px,1fr) minmax(220px,1.6fr) auto;align-items:center;gap:14px;padding:13px;margin-top:9px;background:var(--card);border:1px solid var(--line);border-radius:5px}
.chips{display:flex;flex-wrap:wrap;gap:7px;margin:6px 0}.chip{color:var(--ink);background:var(--card);border-color:var(--line);padding:6px 10px;font-size:13px}.chip.on{background:linear-gradient(#7fa24f,#476b26);border-color:#36521c;color:#fff}
.news{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(330px,100%),1fr));gap:13px;margin-top:15px}
.news article{padding:15px 16px;background:var(--card);border:1px solid var(--line);border-radius:3px;box-shadow:0 2px 4px #5a3d1a40}.news article.event{border-top:5px solid #a63420}.news article.festival{border-top:5px solid #c98a12}.news article.daily{border-top:5px solid #3f5f78}.news article.lead{grid-column:1/-1}.news article.lead h3{font-size:24px}.news p{margin:7px 0 0;line-height:1.6}
/* Fejlesztői fül */
.devsplit{display:grid;grid-template-columns:230px minmax(0,1fr);gap:16px;margin-top:14px}
.devitem{display:block;width:100%;text-align:left;margin:5px 0}

/* ---------------- 6. VILÁGTÉRKÉP */
.map-toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px}.map-toolbar .sub{margin-left:auto}
.map-layout{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:14px;align-items:start}
.map-canvas{display:block;width:100%;height:min(70vh,740px);min-height:380px;background:#0d1417;border:1px solid var(--line);border-radius:4px;touch-action:none;cursor:grab}
.map-canvas:active{cursor:grabbing}
#mapAction .eyebrow{margin:0 0 4px;text-transform:uppercase}
#mapAction .work{margin-top:13px;padding-top:12px;border-top:1px solid var(--line-soft)}
.site-art{display:block;width:150px;margin:2px auto 6px}
.map-frame{position:relative;overflow:hidden;border:2px solid var(--bronze);border-radius:4px;box-shadow:0 0 0 1px #2b1c0c}.map-ground{position:absolute;inset:0;width:100%;height:100%}.map-frame .map-canvas{position:relative;border:0;border-radius:0}.map-ground+.map-canvas{background:none}
/* A hexán megnyíló menü */
.map-layout{position:relative}
.map-menu{position:absolute;z-index:12;width:290px;max-width:calc(100% - 12px);max-height:460px;overflow:auto;padding:13px;color:var(--ink);background:linear-gradient(160deg,#f6ebd0,#e4cf9f);border:3px solid var(--bronze);border-radius:6px;box-shadow:0 0 0 2px #2b1c0c,0 10px 30px #000b;--gold:#6e2414;--gold-soft:#84501f;--num:#6e2414;--ink:#35261a;--muted:#5d4a35;--card:#fbf3dd;--deep:#e6d4ab;--track:#b79f74;--line:#a9834d;--line-soft:#cfb482;--good:#33591f;--bad:#9b2a18}
.map-menu h3{padding-right:28px}.map-menu .close{position:absolute;right:7px;top:7px;width:28px;height:28px;padding:0;line-height:1}
.map-menu .opts{display:grid;gap:6px;margin-top:9px}.map-menu .opt{display:flex;align-items:center;gap:9px;width:100%;padding:9px 11px;text-align:left;color:var(--ink);background:var(--card);border:1px solid var(--line);box-shadow:0 1px 2px #5a3d1a40}.map-menu .opt span{flex:1}.map-menu .opt small{display:block;font-size:12px}.map-menu .opt b{color:var(--gold)}.map-menu .opt em{font:bold 17px Georgia;color:var(--num)}.map-menu .opt.on{background:#ffe9a8;border-color:#c98a12}
.map-menu:has(.squads-row){width:350px;max-height:570px}.squads-row{gap:5px;margin-top:8px}.map-menu .haul{margin:9px 0 0;font:14px/1.4 var(--sans)}
.map-menu .men{max-height:190px;overflow:auto;padding-right:3px}.map-menu .men .opt{padding:5px 9px}
.map-legend{display:flex;gap:13px;flex-wrap:wrap;margin-top:10px;font:13px var(--sans);color:var(--muted)}
.map-legend span{display:inline-flex;align-items:center;gap:6px}.map-legend i{width:13px;height:13px;border:1px solid #6b4a2288;border-radius:3px}

/* ---------------- 7. KIS KÉPERNYŐK: a menü alulra kerül, minden egy oszlopba rendeződik */
@media(max-width:1500px){.res .unit{display:none}.brand{letter-spacing:1px;font-size:18px}.stats{gap:10px}}
/* Lakatok */
.lock-ic{width:18px;height:18px;vertical-align:-3px}.locked-part{position:relative}
nav button.locked{filter:saturate(.35) brightness(.8)}nav .nav-lock{margin-left:auto;font-style:normal;line-height:0}nav button:not(.locked) .nav-lock,nav button.locked i{display:none}nav button .nav-lock svg{width:22px;height:22px;padding:0;border:0;border-radius:0;background:none}
.hotspot.closed img{filter:grayscale(.75) brightness(.75)}.hotspot .hot-lock{position:absolute;left:50%;top:38%;transform:translate(-50%,-50%);width:40%;max-width:44px;height:auto;filter:drop-shadow(0 2px 3px #000a)}
.lock-card{display:grid;grid-template-columns:auto minmax(0,1fr);gap:13px;align-items:center;padding:13px 15px;text-align:left;color:var(--ink);background:repeating-linear-gradient(135deg,#d9c594,#d9c594 9px,#d2bc87 9px,#d2bc87 18px);border:1px dashed #7a5526;border-radius:5px;box-shadow:none}.lock-card>.ic{width:42px;height:42px}.lock-card b{display:block;font:bold 17px Georgia;color:var(--gold)}.lock-card small{display:block;color:#4b3a28}
.next-lock .lock-card{width:100%;padding:10px 12px}.next-lock .lock-card>.ic{width:32px;height:32px}.next-lock .lock-card>span{min-width:0}.lock-page{max-width:640px}.unlock{text-align:center}.unlock .big-lock{width:74px;height:74px;margin:2px auto 6px;display:block}.unlock h2{font-size:27px}.unlock .choice{align-items:center}.unlock .choice span{text-align:left}
#tip{position:fixed;z-index:50;max-width:270px;padding:9px 12px;pointer-events:none;color:#fbeed0;background:#241a12f5;border:1px solid #d9a24a;border-radius:5px;box-shadow:0 5px 16px #000a;font:13px/1.4 var(--sans)}#tip b{display:block;color:#ffd98c;font-size:14px}#tip[hidden]{display:none}
/* Ösvények */
.route-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(235px,100%),1fr));gap:14px;margin-top:14px}
.route{display:flex;flex-direction:column;padding:0;overflow:hidden;text-align:left;color:var(--ink);background:var(--card);border:3px solid #7a5526;border-radius:6px;box-shadow:0 3px 8px #3a1a0a66}.route.picked{border-color:#e8a51e;box-shadow:0 0 0 3px #e8a51e88,0 3px 8px #3a1a0a66}.route:disabled{opacity:.62}
.route-name{padding:8px 10px;text-align:center;font:bold 16px/1.2 Georgia;color:#ffe9b8;background:linear-gradient(#9b3220,#661a0e);border-bottom:2px solid #c99a51}
.route-art{height:118px;display:grid;place-items:center;background:radial-gradient(circle at 50% 35%,#8fa37a,#2c4236 78%)}.route.mountain .route-art{background:radial-gradient(circle at 50% 35%,#9a958c,#3b3733 78%)}.route-art img{height:112px;max-width:92%;object-fit:contain;filter:drop-shadow(0 5px 6px #0008)}
.route-body{display:grid;gap:7px;padding:11px 13px 13px;font:13px/1.4 var(--sans)}.route-line{display:flex;justify-content:space-between;gap:8px;align-items:center}.route-line b{font-size:14px}.risk{letter-spacing:2px;color:#a63420;font-size:15px}.risk i{font-style:normal;opacity:.22}
.route-prize{display:flex;align-items:center;gap:8px;padding:6px 8px;background:var(--deep);border:1px solid var(--line-soft);border-radius:4px}.route-prize img{width:34px;height:34px;object-fit:contain}.route-prize.rare{border-color:var(--gold)}.school{margin-top:26px;padding-top:14px;border-top:1px solid var(--line);scroll-margin-top:90px}.school-jump{justify-content:flex-start;margin-top:12px}
.route-pay{display:flex;flex-wrap:wrap;gap:5px}.route-pay span{padding:2px 8px;background:var(--deep);border:1px solid var(--line-soft);border-radius:11px}
.route-foot{margin-top:auto;padding:8px;text-align:center;font:bold 14px var(--sans);color:#3a2600;background:linear-gradient(#ffd76a,#d9961f);border-top:1px solid #7a5526}.route:disabled .route-foot{background:#b9a883}
/* Felszerelés: az alak körül a helyek, alatta a raktár */
.doll{margin-top:10px;display:grid;grid-template-columns:76px minmax(0,1fr) 76px;grid-template-areas:"ring head acc" "main fig off" "main fig off" "body fig feet";gap:8px;justify-items:center;align-items:center;padding:12px;background:radial-gradient(circle at 50% 40%,#5f4a35,#241a12 85%);border:2px solid var(--bronze);border-radius:6px}
.doll .commander-figure{grid-area:fig;width:150px;height:222px;margin:0}
.doll-slot{position:relative;width:74px;height:74px;padding:3px;display:grid;place-items:center;background:linear-gradient(#d8c293,#b89c65);border:2px solid #6b4a22;border-radius:4px;box-shadow:inset 0 0 9px #4a2f1299;color:#5d4a35}.doll-slot.filled{background:linear-gradient(#fff3cf,#dcc592);border-color:#e0b565}.doll-slot.can{border-color:#7fc34f;box-shadow:0 0 0 3px #7fc34f88}.doll-slot img{width:100%;height:100%;object-fit:contain}.doll-slot small{font:11px/1.15 var(--sans);color:#4b3a28}
.doll-off{position:absolute;right:-7px;top:-7px;width:24px;height:24px;padding:0;border-radius:50%;font-size:14px;line-height:1;z-index:1}
.doll-cell{position:relative}
.bag{display:grid;grid-template-columns:repeat(auto-fill,minmax(58px,1fr));gap:5px;margin-top:10px;padding:9px;min-height:76px;background:#3a2a1c;border:2px solid var(--bronze);border-radius:6px}.bag.can{box-shadow:0 0 0 3px #7fc34f88}
.bag-item{position:relative;aspect-ratio:1;padding:3px;background:linear-gradient(#e6d4ab,#c5ab72);border:1px solid #7a5526;cursor:grab}.bag-item img{width:100%;height:100%;object-fit:contain;pointer-events:none}.bag-item em{position:absolute;right:2px;bottom:1px;padding:0 4px;border-radius:7px;font:bold 11px/15px var(--sans);color:#fff;background:#3a2413}.bag i{aspect-ratio:1;border:1px solid #5b4430;border-radius:4px;background:#0002}
/* Küldetések listája és a sárga jutalomgomb */
.claim{font-weight:bold;font-size:16px;padding:10px 22px}.claim small{display:block;color:inherit}.claim:not(:disabled){background:linear-gradient(#ffe07a,#e9ae1f);border-color:#8a5a08;color:#3a2600;box-shadow:0 0 16px #e8a51e99}
.quest-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px;padding:9px 13px;color:#ffe9b8;background:linear-gradient(#4d3a27,#2b2118);border:2px solid var(--bronze);border-radius:5px 5px 0 0}.quest-head b{font:bold 18px Georgia}.quest-head small{color:#d8c5a0}
.quests{border:2px solid var(--bronze);border-top:0;border-radius:0 0 5px 5px;overflow:hidden}
.q-row{display:grid;grid-template-columns:42px minmax(0,1fr) auto;gap:11px;align-items:center;padding:9px 12px;background:var(--card);border-top:1px solid var(--line)}.q-row:first-child{border-top:0}.q-row.on{background:#fff3cc}.q-row.done{background:#e3efcf}.q-row.off{background:#dccba0}.q-row.off .q-icon{filter:grayscale(1)}
.q-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:5px;font-size:22px;color:#ffe3ab;background:radial-gradient(circle at 35% 25%,#a63420,#4a120a);border:2px solid #c7a568}.q-row b{font:bold 16px/1.25 Georgia;color:var(--gold)}.q-row p{margin:1px 0 4px;font:13px/1.35 var(--sans)}
.q-pay{display:flex;flex-wrap:wrap;gap:3px 12px;font:12px var(--sans);color:var(--muted)}.q-side{display:flex;align-items:center;gap:9px}.q-count{min-width:44px;text-align:center;font:bold 17px Georgia;color:var(--num)}
.q-btn{width:42px;height:42px;padding:0;font-size:22px;line-height:1;border-radius:5px}.q-btn.no{background:linear-gradient(#8f7a5c,#5e4a33);font-size:17px}.q-btn.yes{color:#fff;background:linear-gradient(#7fb24a,#41701f);border-color:#2c4d14;box-shadow:0 0 13px #7fb24a}
/* Laktanya: seregtábla */
.army{display:grid;gap:9px;margin-top:15px}
.army-row{display:grid;grid-template-columns:215px minmax(0,1fr) auto;gap:12px;align-items:center;padding:9px 11px;background:linear-gradient(100deg,#6e1d10,#47110a);border:2px solid #c99a51;border-radius:6px;box-shadow:0 2px 6px #3a1a0a77}.army-row.garrison{background:linear-gradient(100deg,#35536b,#1f3445)}.army-row.can,.army-row.drop{box-shadow:0 0 0 3px #7fc34f}
.army-name{color:#f4d9ae;font:13px/1.4 var(--sans);min-width:0}.army-name h3{color:#ffe9b8;font-size:18px}.army-name .pill{padding:1px 8px}.army-name em{font:bold 19px Georgia;color:#ffe08a}
.army-men{display:grid;grid-template-columns:repeat(auto-fill,68px);gap:6px}
.man{position:relative;width:68px;height:84px;padding:0;overflow:hidden;border:2px solid #8a6a3a;border-radius:4px;background:linear-gradient(#9db4bf,#5d7466);color:#fff}.man.ranged{background:linear-gradient(#b9c79c,#4f6a45)}.man.sel{border-color:#ffd24a;box-shadow:0 0 0 3px #ffd24a}.man .bust{position:absolute;inset:0 0 17px;width:100%;height:65px;object-fit:cover;object-position:50% 0;pointer-events:none}
.face{flex:none;width:62px;height:62px;overflow:hidden;border:2px solid #c99a51;border-radius:5px;background:linear-gradient(#b7c6cc,#6d8272)}.face .bust{display:block;width:100%;height:100%;object-fit:cover}.soldier-top .who{flex:1;min-width:0}.choice .bust{border-radius:4px;background:linear-gradient(#b7c6cc,#6d8272)}
.unit-pic{flex:none;width:92px;height:92px;object-fit:contain}.unit-art{display:block;width:100%;height:170px;object-fit:contain;filter:drop-shadow(0 4px 5px #0005)}
.horse-art,.pick-icon{overflow:hidden}.horse-card .horse-art{width:118px;height:112px;border-radius:6px;background:linear-gradient(#cfdcd8 55%,#b9a36c 56%,#a98f58)}.pick .pick-icon{width:74px;height:70px;border-radius:6px;background:linear-gradient(#cfdcd8 55%,#b9a36c 56%,#a98f58)}.horse-art img,.pick-icon img{display:block;width:94%;height:94%;object-fit:contain}.mount img{width:44px;height:42px;object-fit:contain}.opt>img{flex:none;width:40px;height:38px;object-fit:contain}.modal-pic{text-align:center}.modal-pic img{height:130px}.man.busy .bust{filter:grayscale(1) brightness(.6)}
.man>b{position:absolute;left:0;right:0;bottom:0;height:18px;padding:0 3px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;font:bold 11px/18px var(--sans);background:#241a12e6;color:#fbeed0}.man>em{position:absolute;right:0;top:0;padding:0 5px;font:bold 12px/17px var(--sans);color:#ffe9b8;background:#241a12d9;border-radius:0 0 0 5px}.man>i{position:absolute;left:1px;top:0;font:normal 14px/17px var(--sans);color:#ffd24a;text-shadow:0 1px 2px #000,0 0 3px #000}.man>u{position:absolute;left:-2px;right:-2px;top:27px;padding:2px 0;transform:rotate(-7deg);text-decoration:none;font:bold 10px/1.2 var(--sans);color:#8c2413;background:#fff4d8;border:1px solid #8c2413}.man>s{position:absolute;right:2px;bottom:20px;width:15px;height:15px;border-radius:50%;text-decoration:none;font:bold 12px/15px var(--sans);background:#5b8a3c;color:#fff}
/* Alakulatvezető: vörös-arany kettős keret, csillaggal a tetején */
.man.lead{border-color:#ffd24a;box-shadow:0 0 0 2px #7d1a0e,0 0 0 4px #ffd24a,0 3px 9px #0009}.man.lead.sel{box-shadow:0 0 0 2px #7d1a0e,0 0 0 5px #fff3b0}.man.lead>b{background:linear-gradient(#ffdc6e,#c98a12);color:#3a1a00}.man.lead>i{left:50%;transform:translateX(-50%);padding:0 7px 1px;font-size:13px;line-height:15px;color:#5e170b;text-shadow:none;background:linear-gradient(#ffe89a,#e0a526);border-radius:0 0 7px 7px}
.soldier.leads{border:3px solid #d9a024;box-shadow:0 0 0 2px #7d1a0e,0 4px 12px #5a3d1a66}.soldier.leads .face{border-color:#7d1a0e;box-shadow:0 0 0 2px #ffd24a}
.lead-box{margin:9px 0;padding:8px 11px;color:#fbe9c4;background:linear-gradient(120deg,#7d1a0e,#4c0f07);border:1px solid #d9a24a;border-radius:5px;font:13px/1.45 var(--sans)}.lead-box summary{cursor:pointer;font:bold 15px Georgia;color:#ffe08a}.lead-box ul{margin:6px 0;padding-left:17px}.lead-box b{color:#ffe9b8}.lead-box small{color:#f0d3a0}.orders{display:flex;flex-wrap:wrap;gap:5px;margin:6px 0 4px}.orders .on{color:#3a2200;background:linear-gradient(#ffdc6e,#d9a02b);border-color:#fff0b8}
.quest-week{display:flex;align-items:center;gap:11px;padding:9px 13px;background:#f6e2ae;border:2px solid var(--bronze);border-width:0 2px 1px;font:14px var(--sans)}.quest-week>span{font-size:22px}.quest-week small{display:block}
.players{display:grid;gap:5px;max-width:720px}.players>div{display:flex;align-items:center;gap:10px;padding:8px 11px;background:#fbf1d6;border:1px solid #c9a86a;border-radius:4px;font:14px var(--sans)}.players>div>span:first-child{flex:1;min-width:0;overflow-wrap:anywhere}.players small{display:block}.players .tag.admin{background:#f0cf7a;font-weight:bold}
.hotspot.unbuilt img{filter:grayscale(.85) opacity(.62)}.unit-pic.alarm{display:block;margin:0 auto 4px}.dev-xp{align-items:end}.dev-xp select{max-width:100%}
.man.free{display:grid;place-items:center;background:#0003;border-style:dashed;border-color:#b98f4d77;color:#e2b98288;font-size:22px}.army-row.can .man.free{border-color:#a7e07a;color:#c9f5a5}
.army-act{display:grid;gap:5px}.army-foot{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:9px;font:13px var(--sans);color:var(--muted)}
.army-pick{margin-top:14px;padding:12px;background:var(--deep);border:2px solid #e8a51e;border-radius:6px}.army-pick .soldier{margin-top:8px;max-width:560px}
@media(max-width:1250px){header{gap:8px;padding:0 10px}.brand{font-size:15px;letter-spacing:0}.admin-toggle{padding:4px 7px;font-size:12px}.stats{gap:5px}.res .coin{width:28px;height:28px;box-shadow:0 0 0 1px #3a2713}.res .coin .ic{width:17px;height:17px}.res .val{padding:3px 7px 3px 11px;font-size:12px}.res b{font-size:13px}.account-link{padding:5px 8px;font-size:12px}}
@media(max-width:1150px){.camp-layout{grid-template-columns:1fr}.camp-side{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px}}
@media(max-width:1000px){
 .squad-pair.two,.versus{grid-template-columns:minmax(0,1fr)}.side.foes{max-width:none}.vs{text-align:center}
 .character-shell,.map-layout,.campaign-row,.devsplit,.works,.sheet-cols{grid-template-columns:minmax(0,1fr)}
 .campaign-row{gap:11px}
 .map-canvas{height:56vh}
 header{height:auto;min-height:64px;flex-wrap:wrap;padding:7px 12px;gap:6px 12px}nav{top:0;padding-top:84px;z-index:13}
}
@media(max-width:760px){
 header{min-height:54px;position:relative}.squad-banner{top:0;padding:9px 12px}.squad-banner h2{font-size:22px}.cal{display:none}
 header{column-gap:8px}.brand{font-size:14px;letter-spacing:0}.mail-btn{width:36px;height:32px}.admin-toggle{padding:4px 6px;font-size:11px;gap:4px}.stats{margin:0;width:100%;justify-content:space-between;flex-wrap:wrap;gap:4px 2px;font-size:12px}
 .stats .res .coin{width:24px;height:24px}.stats .res .val{padding:2px 6px 2px 10px}.res.raid{order:9;width:100%}.res.raid .val{flex:1;text-align:center}.treaty{flex-wrap:wrap}.treaty>div:first-child{flex:1 1 170px}
 .res .coin{width:28px;height:28px;box-shadow:0 0 0 1px #3a2713}.res .coin .ic{width:17px;height:17px}.res .val{padding:2px 7px 2px 11px;font-size:12px}.res b{font-size:13px}
 .account-link{position:absolute;right:10px;top:8px;padding:5px 9px}.long{display:none}
 .statline{gap:3px 9px;padding:8px 7px;font-size:12px}.statline span{gap:4px}.pack-item{flex:1 1 140px}.pack-item span{flex:1}
 nav{top:auto;right:0;width:auto;flex-direction:row;gap:3px;padding:5px 5px calc(5px + env(safe-area-inset-bottom));border-right:0;border-top:3px solid var(--bronze);overflow:visible;background:#211d19}
 nav button{flex:1 1 0;min-width:0;flex-direction:column;gap:2px;padding:4px 0;font-size:11px;text-align:center;border-color:transparent;border-radius:5px;background:none;box-shadow:none}
 nav button svg{width:30px;height:30px;padding:6px}nav button i{right:4px;top:0}
 nav:has(button:nth-child(7)){gap:1px;padding-inline:2px}nav:has(button:nth-child(7)) button{font-size:9.5px}
 main{margin-left:0;padding:12px 10px 96px}
 .heading h2{font-size:18px;padding:5px 15px}.heading .sub{font-size:12px;padding:4px 10px}
 .panel{padding:13px}
 .hotspot span{padding:1px 3px;top:calc(100% - 4px)}.hotspot span small{margin:0;line-height:1}
 .army-row{grid-template-columns:minmax(0,1fr) auto}.army-men{grid-column:1/-1;grid-row:2;grid-template-columns:repeat(auto-fill,minmax(58px,1fr))}.man{width:100%}
 .q-row{gap:6px 9px;padding:9px 8px;grid-template-columns:42px minmax(0,1fr)}.q-side{grid-column:2;justify-content:flex-start}.q-side:empty{display:none}.q-count{min-width:0}.nav-lock{position:absolute;right:6px;top:0}.doll{grid-template-columns:70px minmax(0,1fr) 70px;padding:9px 6px}.doll-slot{width:68px;height:68px}
 .training-hero{display:block}.training-hero img{width:100%;height:140px}
 .tabs button{flex:1 1 auto;padding:8px 9px;font-size:13px}.pin{width:26px;height:26px}.empire>div{width:700px}
 #toasts{right:12px;left:12px;bottom:82px;max-width:none}
 .map-toolbar .sub{margin-left:0;width:100%}
}
@media(prefers-reduced-motion:reduce){*{transition:none!important}}
@media(min-width:761px) and (max-width:1420px){.stats{gap:6px}.res .val{padding-right:8px}#calendar{display:none}}
.stat-table th,.stat-table td{text-align:left!important}.stat-table td:last-child{color:var(--muted);font-weight:normal}.forge-grid table{table-layout:fixed}.forge-grid tr>:first-child{width:150px}
.purse{margin-right:3px;width:26px;height:26px;object-fit:contain;vertical-align:middle;flex:none}.map-menu .purse{width:20px;height:20px}.route-pay>span,.q-pay>span{display:inline-flex;align-items:center;gap:5px}.res .coin .ic:has([href="#i-gold"]){width:29px;height:29px}@media(max-width:1250px){.res .coin .ic:has([href="#i-gold"]){width:22px;height:22px}}
.money{white-space:nowrap}.money i{display:inline-block;width:1.4em;height:1.4em;min-width:18px;min-height:18px;margin:0 .35em 0 .2em;vertical-align:-.36em;background:url(assets/coin_gold.webp) center/contain no-repeat}.money i.arg{background-image:url(assets/coin_silver.webp)}.money i:last-child{margin-right:0}
.vitals{display:flex;flex-wrap:wrap;gap:2px 12px;margin-top:3px;font:13px var(--sans)}.vitals span:first-child b{color:#a4231a}.vitals b,.crit{color:#8a5200}.table-wrap{overflow-x:auto}.stat-table th small{display:block;font-weight:normal}.stat-table td{min-width:120px;vertical-align:top;text-align:left}.modalbox:has(.campaign-pick){width:min(900px,100%);max-width:900px}
.route-pay .money,.q-pay .money{padding:0;border:0;background:none}.map-menu .opt em img{display:block;width:34px;height:30px;object-fit:contain}
.map-menu .opt.first{background:#ffe9a8;border-color:#c98a12}.map-menu .opt.work{margin-top:7px;background:#dfe6cb;border:1px dashed #64793f;border-left:5px solid #64793f}.map-menu .opt.work b{color:#3b5220}
.leader-pick{display:flex;align-items:center;gap:12px;text-align:left}.leader-pick small{display:block}
.tiers{display:grid;gap:7px;margin:10px 0;padding:0;list-style:none}.tiers li{display:flex;gap:9px;opacity:.72}.tiers li.on{opacity:1}.tiers i{flex:none;width:27px;height:27px;display:grid;place-items:center;border-radius:50%;font:bold 12px Georgia;border:1px solid var(--line);background:var(--deep)}.tiers li.on i{color:#fff;background:#4f7d2d}.tiers em{font-size:12px;color:var(--muted)}.tiers small{display:block}.tactic .tier{font:12px var(--sans);padding:1px 7px;border:1px solid currentColor;border-radius:9px}.tactic .gain{color:#e9cf93}.encounter .crit{color:#ffc861}.fighter .weak{display:block;margin-top:3px;font:bold 12px var(--sans);color:#ffc861}
.forge-grid{margin-top:12px;padding:13px;background:var(--card);border:1px solid var(--line);border-radius:6px}.forge-grid>.title-row img{width:64px;height:64px;object-fit:contain}.forge-grid table{width:100%;min-width:470px;border-collapse:separate;border-spacing:4px;font:15px var(--sans)}.forge-grid th{padding:4px 6px;text-align:left;font:bold 14px Georgia;white-space:nowrap}.forge-grid th small{display:block;font:11px var(--sans);color:var(--muted)}.forge-grid tfoot th{text-align:center}.forge-grid td{position:relative;height:40px;text-align:center;font-weight:bold;border:1px solid #0003;border-radius:4px;background:color-mix(in srgb,var(--c) var(--k),#f7efd9)}.forge-grid td.far{opacity:.5}.forge-grid td.mine{opacity:1;outline:3px solid #6e2414}.forge-grid td em{position:absolute;right:3px;top:0;font-size:10px;color:#6e2414}.forge-grid tr{--c:#9b8a66}.forge-grid tr.yellow{--c:#e8b820}.forge-grid tr.green{--c:#3fae4d}.forge-grid tr.blue{--c:#3f86e0}.forge-grid tr.purple{--c:#a04bd6}.forge-grid tr.red{--c:#e2443a}.forge-grid tbody th i{display:inline-block;width:12px;height:12px;margin-right:6px;border-radius:50%;background:var(--c);border:1px solid #0005}
@media(max-width:520px){.forge-grid{padding:9px}.forge-grid table{min-width:0;border-spacing:2px;font-size:13px}.forge-grid tr>:first-child{width:62px}.forge-grid th{padding:3px 1px;font-size:12px;white-space:normal}.forge-grid tbody th i{margin-right:3px;width:9px;height:9px}}
.page-ic{display:inline-block;width:20px;height:26px;background:linear-gradient(#fffbe8,#efd991);border:1px solid #8d774b;border-radius:2px}.lair-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-top:10px}.lair-grid .card{text-align:center}.lair-grid img{display:block;width:100%;height:130px;object-fit:contain}.lair-grid small{display:block}
.modalbox:has(.sheet-cols){width:min(840px,100%);max-width:840px}
/* Kovácsműhely */
.smith-pic{position:relative;display:inline-block;flex:none;width:52px;height:52px}.smith-pic img{width:100%;height:100%;object-fit:contain}.smith-pic.large{width:88px;height:88px}.smith-pic em{position:absolute;right:-3px;bottom:-2px;padding:1px 6px;font:bold 13px/1.25 var(--sans);color:#3a2600;background:linear-gradient(#ffe07a,#e0a01c);border:1px solid #7a5526;border-radius:9px}
.forge-ladders{display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:12px;margin-top:10px}.forge-ladders ol{display:grid;grid-template-columns:repeat(5,1fr);gap:5px;margin:6px 0 0;padding:0;list-style:none}.forge-ladders li{padding:6px 3px;text-align:center;font:12px/1.35 var(--sans);background:#dccba0;border:1px solid var(--line);border-top:5px solid #9b8a66;border-radius:5px;opacity:.75}.forge-ladders li.ok{background:var(--card);opacity:1;border-top-color:#5f8f3a}.forge-ladders li b{display:block;font:bold 14px Georgia}.forge-ladders li small{display:block;font-size:11px}
.forge-ladders li.yellow{border-top-color:#e8b820}.forge-ladders li.green{border-top-color:#3fae4d}.forge-ladders li.blue{border-top-color:#3f86e0}.forge-ladders li.purple{border-top-color:#a04bd6}.forge-ladders li.red{border-top-color:#d8352c}.forge-ladders .sub{margin-left:8px}
.forge-kinds{display:flex;flex-wrap:wrap;gap:7px;margin-top:8px}.forge-kinds button{display:grid;justify-items:center;gap:1px;width:104px;padding:7px 4px;font:13px/1.25 var(--sans);color:var(--ink);background:var(--card);border:1px solid var(--line);box-shadow:none}.forge-kinds button.on{background:#fff3cc;border-color:#a63420;box-shadow:0 0 0 2px #a63420}.forge-kinds img{width:46px;height:46px;object-fit:contain}
.forge-kinds.types button{width:112px;border-width:2px}.forge-kinds.types img{width:54px;height:54px}.forge-kinds.kinds{margin-top:9px;padding:10px;background:var(--deep);border:1px solid var(--line);border-radius:6px}.forge-kinds button:disabled{opacity:.5}

.officer .face{width:56px;flex:none}.urgent,.saga{margin-bottom:16px;padding:13px 15px;background:#fff3cc;border:2px solid #a63420;border-radius:6px}.saga{background:var(--card);border-color:var(--bronze)}.saga.off{padding:9px 13px;border-width:1px}.saga.off p{margin:2px 0 0}.urgent h3,.saga h3{margin:3px 0 5px}.urgent .q-pay{margin:6px 0 9px}.q-task{display:flex;flex-wrap:wrap;align-items:center;gap:9px;margin-top:8px}.q-task .bar{flex:1 1 120px}.q-task .needs{margin:0}
.todo-box{margin-top:8px;padding:10px 12px;background:#fffbe9;border:1px solid var(--line);border-left:4px solid #4f7d2d;border-radius:5px}.todo-box p{margin:4px 0 0}.todo-box ol{margin:5px 0 0;padding-left:21px;line-height:1.5}
.plan{position:relative}.plan.fresh{outline:2px solid #a63420}.new-tag{position:absolute;top:-9px;right:9px;padding:2px 9px;font:bold 11px var(--sans);color:#fff;background:#a63420;border-radius:10px}.plan-found>img{width:120px;height:120px;object-fit:contain}.plan-found .plan-pages{justify-content:center;margin:8px 0}.plan-pages i.fresh{outline:2px solid #a63420}
.digest .events{max-height:none;margin:4px 0 10px}.digest h3{margin:12px 0 4px}.digest-sum{display:flex;flex-wrap:wrap;gap:18px;margin:6px 0}.digest-sum span{display:flex;align-items:center;gap:6px}.flows{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:0 22px}.flow>div{display:flex;justify-content:space-between;gap:12px;padding:4px 0;border-bottom:1px solid #c9b07a80}.flow>div b{white-space:nowrap}.digest-sum img{width:24px;height:24px;object-fit:contain}
.duty{border-top:1px solid #0002;margin:10px 0;padding-top:8px}.pill.named{background:#7a1f16;color:#fbe6b4;border-color:#4e120c}
.saga-steps{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0;padding:0;list-style:none}.saga-steps li{padding:3px 10px;font:12px var(--sans);color:var(--muted);background:var(--deep);border:1px solid var(--line);border-radius:12px}.saga-steps li.past{color:#fff;background:#4f7d2d}.saga-steps li.now{font-weight:bold;color:var(--ink);background:#fff3cc;border-color:#a63420}
.people-head{margin-top:14px;background:var(--deep)}.people-head small{display:block;font:11px/1.3 var(--sans)}.devitem.pic{display:flex;align-items:center;gap:9px;text-align:left}.devitem.pic img{width:38px;height:38px;object-fit:contain;flex:none}.devitem.pic small{display:block;font:11px/1.3 var(--sans);color:inherit;opacity:.85}.devitem.pic.on{outline:2px solid #a63420}.dev-head{display:flex;gap:13px;align-items:center}.dev-head>img{width:110px;height:110px;object-fit:contain;flex:none;background:var(--deep);border:1px solid var(--line);border-radius:6px}.dev-head h3{margin:0}.dev-glow{display:flex;flex-wrap:wrap;gap:4px}.dev-glow img{width:42px;height:42px;object-fit:contain}.dev-stats input{width:76px;text-align:center}.dev-stats th:first-child,.dev-grid th:first-child{text-align:left}.code-note textarea{min-height:96px;background:#fffbe9;border-color:#a63420}#devdetail .field{margin-top:12px}
@media(max-width:760px){.dev-head>img{width:80px;height:80px}.dev-stats input{width:58px}}@media(max-width:520px){.forge-kinds.types button{width:calc(33.3% - 5px)}}
.forge-card{display:grid;grid-template-columns:minmax(210px,.8fr) 2fr;gap:12px;align-items:start;margin-top:10px;padding:11px;background:var(--card);border:1px solid var(--line);border-radius:6px}.forge-have{display:flex;gap:11px;align-items:center}.forge-have h4,.forge-have p{margin:0}.forge-have p{margin-top:4px;font:13px/1.35 var(--sans)}.forge-ways{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.forge-way{padding:8px 10px;background:var(--deep);border:1px solid var(--line-soft);border-radius:5px}.way-head{display:flex;justify-content:space-between;gap:8px;font:14px/1.3 var(--sans)}.way-head b{font:bold 15px Georgia;color:var(--gold)}.forge-way.done{opacity:.8}.forge-next{display:flex;gap:9px;align-items:center;margin:6px 0;font:13px/1.35 var(--sans)}.forge-next b{display:block}.forge-lock{margin:6px 0 0;font:13px/1.4 var(--sans)}.forge-new{display:grid;gap:8px;align-content:start}.hero-extra .needs .need img{width:26px;height:26px;margin:0;object-fit:contain}.smith-levels{margin-top:10px}.smith-levels summary{cursor:pointer;font-weight:bold}
.plan{display:grid;gap:8px;align-content:start}.plan.done{background:#e3efcf}.plan-pages{display:flex;gap:5px;align-items:center;font:13px var(--sans)}.plan-pages i{width:20px;height:26px;background:#d3c094;border:1px dashed #8d774b;border-radius:2px}.plan-pages i.on{background:linear-gradient(#fffbe8,#efd991);border-style:solid}.plan-pages b{margin-left:5px}
/* Hadsereg-tapasztalat, célok, rendeletek, szakaszminta, kémek */
.army-ic{width:1.25em;height:1.25em;vertical-align:-.25em;fill:#a63420}.army-xp{display:inline-flex;align-items:center;gap:6px;font:bold 22px Georgia}.army-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 18px;margin:10px 0;padding:9px 13px;background:#fff3cc;border:1px solid var(--line);border-left:4px solid #a63420;border-radius:5px}.army-bar>span:not(.army-xp){flex:0 1 auto}.army-bar small{display:block;max-width:46ch}.army-bar button{margin-left:auto}
.posts{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0}.focus-now{display:flex;gap:12px;align-items:center;margin-top:10px;padding:11px 14px;background:#fff3cc;border:1px solid var(--line);border-left:4px solid #4f7d2d;border-radius:5px}.focus-now>div{flex:1;max-width:520px}.focus-now b,.focus-now small{display:block}.focus-now.none{border-left-color:#a63420}.focus-now .badge,.decree .badge{flex:none;display:grid;place-items:center;width:46px;height:46px;color:#ffe2a0;background:linear-gradient(145deg,#8f2f20,#3c1510);border:2px solid #b98a35;border-radius:8px}.focus-now .badge svg,.decree .badge svg{width:28px;height:28px}
.grid.decrees{grid-template-columns:repeat(auto-fill,minmax(min(235px,100%),1fr))}.decree{display:grid;gap:7px;align-content:start}.decree .title-row{justify-content:flex-start;gap:10px}.decree h4,.decree p{margin:0}.decree .gain{font-weight:bold;color:#3c6320}.decree.on{background:#e3efcf;border-color:#4f7d2d}.decree.rest{opacity:.68}
.design p{margin:7px 0}.design-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:8px;text-align:center;font:13px var(--sans)}.design-row small{display:block}.stepper{display:flex;justify-content:center;align-items:center;gap:8px;margin:4px 0}.stepper b{min-width:22px;font:bold 20px Georgia}.stepper button{min-width:36px;padding:4px 0}@media(max-width:520px){.design-row{gap:4px}.stepper{gap:3px}.stepper button{min-width:30px}.design{padding-inline:8px}}
.field-note{display:grid;gap:4px;margin:10px 0 0;padding:9px 12px;font:14px/1.4 var(--sans);background:#0004;border:1px solid #7b563c;border-radius:5px}.field-note .good{color:#a5cf86}.field-note .bad{color:#f3a28b}.map-menu .field-note{background:var(--deep);border-color:var(--line)}.map-menu .field-note .good{color:#3c6320}.map-menu .field-note .bad{color:#a63420}
.grid.spies{grid-template-columns:repeat(auto-fill,minmax(min(230px,100%),1fr))}.spy{display:grid;gap:6px;align-content:start}.spy h4,.spy p{margin:0}.spy.on{background:#fff3cc}.spy.danger{border:2px solid #a63420}
/* [FEJLŐDÉSI FA] Közös kinézet a parancsnok képességeihez és a kutatásokhoz. A --hue az ág színe. */
.tree{--hue:#d9563c;margin-top:12px;border:3px solid var(--bronze);border-radius:7px;overflow:clip;color:#e9dcc0;background:radial-gradient(ellipse at 40% 0,color-mix(in srgb,var(--hue) 20%,transparent),transparent 62%),repeating-linear-gradient(135deg,#ffffff05 0 2px,transparent 2px 7px),linear-gradient(#211d1a,#12100f);box-shadow:inset 0 0 50px #000c}
.tree.b-war,.tree.b-arms{--hue:#d9563c}.tree.b-house,.tree.b-life{--hue:#6fae3f}.tree.b-state,.tree.b-lore{--hue:#4f97cf}.tree.b-scout,.tree.b-build{--hue:#dda52f}.tree.b-line,.tree.b-shield{--hue:#4f97cf}.tree.b-strike,.tree.b-legion{--hue:#d9563c}.tree.b-hail,.tree.b-favour{--hue:#6fae3f}.tree.b-staff,.tree.b-market{--hue:#dda52f}
.tree-tabs{display:grid;grid-template-columns:repeat(4,1fr);border-bottom:2px solid #000}.tree-tabs button{--c:#d9563c;display:grid;gap:2px;justify-items:center;padding:10px 5px 8px;color:#cdbd9c;background:#0005;border:0;border-bottom:3px solid transparent;border-radius:0;box-shadow:none;text-shadow:none;font:bold 14px Georgia}.tree-tabs .b-house,.tree-tabs .b-life{--c:#6fae3f}.tree-tabs .b-state,.tree-tabs .b-lore{--c:#4f97cf}.tree-tabs .b-scout,.tree-tabs .b-build{--c:#dda52f}.tree-tabs .b-line,.tree-tabs .b-shield{--c:#4f97cf}.tree-tabs .b-hail,.tree-tabs .b-favour{--c:#6fae3f}.tree-tabs .b-staff,.tree-tabs .b-market{--c:#dda52f}
.tree-tabs button small{font:12px var(--sans);color:#a4957a}.tree-tabs button.on{color:#fff;background:color-mix(in srgb,var(--c) 30%,#0006);border-bottom-color:var(--c)}.tree-tabs button.on small{color:#e9dcc0}
.tree-body{display:grid;grid-template-columns:minmax(0,1fr) 300px}.tree-map{position:relative;max-width:720px;width:100%;margin:0 auto;padding:0}.tree-map>svg{position:absolute;inset:0;width:100%;height:100%}.tree-map line{stroke:#5b5046;stroke-width:3;vector-effect:non-scaling-stroke}.tree-map line.lit{stroke:var(--hue);stroke-width:5}.tree-map line.near{stroke:#a8906a;stroke-dasharray:6 5}
.node{position:absolute;width:19%;transform:translateX(-50%);display:grid;justify-items:center;gap:3px;padding:0;color:#b9aa8c;background:none;border:0;box-shadow:none;text-shadow:none;font:12px/1.15 var(--sans);min-height:0}.node:hover{filter:none}
.node>i{position:relative;display:grid;place-items:center;width:60px;height:60px;color:#7c7163;background:linear-gradient(145deg,#332d28,#1b1816);border:2px solid #574c41;border-radius:9px;box-shadow:0 3px 7px #000a;transition:.15s}.node>i svg{width:36px;height:36px}.glyph{fill:none;stroke:currentColor;stroke-width:1.700;stroke-linecap:round;stroke-linejoin:round}
.node>span{padding:1px 4px;background:#14110fd9;border-radius:3px;text-align:center}.node .pips{display:flex;gap:3px;position:absolute;bottom:-5px;padding:2px 4px;background:#14110f;border-radius:6px}.pips b{width:7px;height:7px;border:1px solid #8a7a63;border-radius:50%}.pips b.on{background:#ffd766;border-color:#ffd766}
.node.open>i{color:#f3e2b6;border-color:color-mix(in srgb,var(--hue) 75%,#fff);background:linear-gradient(145deg,color-mix(in srgb,var(--hue) 34%,#2a2420),#1d1917)}.node.open>span{color:#f3e2b6}.node.can>i{animation:nodeglow 2.4s ease-in-out infinite}@keyframes nodeglow{50%{box-shadow:0 0 15px 2px var(--hue)}}
.node.on>i{color:#fff;border-color:#ffd766;background:linear-gradient(145deg,color-mix(in srgb,var(--hue) 92%,#fff),color-mix(in srgb,var(--hue) 62%,#000));box-shadow:0 0 12px color-mix(in srgb,var(--hue) 65%,transparent)}.node.on>span{color:#ffe9b8;font-weight:bold}.node.run>i{color:#fff;border-color:#8fd0ff;border-style:dashed}
.node.leaf>i{border-radius:22px 6px 22px 6px}.pips.many{gap:2px;padding:2px 3px}.pips.many b{width:5px;height:5px}.tree-info .gain.full{border-color:#c79bff}
.node.top>i{width:72px;height:72px;border-width:3px;border-radius:50%}.node.sel>i{outline:3px solid #fff3cf;outline-offset:3px}.node:hover>i{transform:scale(1.07)}
.tree-info{padding:16px;background:#0006;border-left:2px solid #000}.tree-info>div{position:sticky;top:84px}.tree-info h3{margin:0;color:#ffe2a0;font-size:20px}.tree-info .title-row{align-items:flex-start;justify-content:flex-start;gap:11px}.tree-info .badge{flex:none;display:grid;place-items:center;width:52px;height:52px;color:#fff;border:2px solid #ffd766;border-radius:9px;background:linear-gradient(145deg,var(--hue),color-mix(in srgb,var(--hue) 45%,#000))}.badge svg{width:32px;height:32px}
.tree-info em,.tree-info small{color:#cbbb9a}.tree-info p{margin:9px 0}.tree-info .gain{padding:8px 10px;background:#ffffff0d;border-left:3px solid var(--hue);border-radius:3px}.tree-info .gain small{display:block;color:#b9aa8c}.tree-info .gain.now{border-color:#ffd766}.tree-info .needs .need{color:var(--ink,#35261a)}.tree-info .bad{color:#ff9d86}.tree-info .good{color:#b6e08a}.tree-info .step-job button{width:100%}.tree-info .wide{width:100%}
.tree-sum{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 0;padding:0;list-style:none}.tree-sum li{padding:4px 9px;background:var(--card);border:1px solid var(--line-soft);border-radius:13px;font:13px var(--sans)}
.tree-foot{display:flex;flex-wrap:wrap;gap:5px 16px;padding:9px 14px;border-top:1px solid #000;background:#0004;font:12px var(--sans);color:#b9aa8c}.tree-foot i{display:inline-block;width:11px;height:11px;margin-right:5px;border-radius:3px;vertical-align:-1px;border:1px solid #574c41;background:#2a2521}.tree-foot .f-open{border-color:var(--hue)}.tree-foot .f-on{background:var(--hue);border-color:#ffd766}
@media(max-width:900px){.tree-body{grid-template-columns:minmax(0,1fr)}.tree-info{position:sticky;bottom:0;z-index:2;padding:11px 13px;background:#1b1714f7;border-left:0;border-top:3px solid var(--hue);max-height:46vh;overflow:auto}.tree-info>div{position:static}.tree-info p{margin:6px 0}}
@media(max-width:760px){.tree-info{bottom:72px}.node{font-size:10.500px}.node>i{width:48px;height:48px}.node>i svg{width:29px;height:29px}.node.top>i{width:56px;height:56px}.tree-tabs button{font-size:12px;padding:8px 2px}.tree-info .lore{display:none}}
@media(prefers-reduced-motion:reduce){.node.can>i{animation:none}}
/* [LEVELEK] Boríték a bal felső sarokban, levélpapír középen. */
.mail-btn{position:relative;flex:none;display:grid;place-items:center;width:42px;height:36px;padding:0}.mail-btn svg{width:26px;height:26px}.mail-btn i{position:absolute;top:-7px;right:-7px;min-width:19px;height:19px;padding:0 4px;border-radius:10px;background:#c23a22;border:1px solid #ffd9a8;color:#fff;font:bold 12px/17px var(--sans);text-align:center}.mail-btn.fresh{border-color:#ffd766}
.mail-sheet{text-align:left}.mail-sheet h2{margin:3px 0 10px}.mail-sheet .paper{padding:15px 17px;background:linear-gradient(#fffaf0,#f7eacb);border:1px solid var(--line-soft);border-radius:4px;box-shadow:inset 0 0 18px #c9a86a55;font:17px/1.55 Georgia}.mail-sheet .seal{float:right;display:grid;place-items:center;width:46px;height:46px;margin:0 0 6px 12px;border-radius:50%;color:#ffe9cf;background:radial-gradient(circle at 35% 30%,#d4553b,#7d1a0e);box-shadow:0 2px 4px #0006}.seal svg{width:27px;height:27px}
.raid-top{display:flex;justify-content:flex-end;margin-bottom:12px}.raid-top button{display:inline-flex;align-items:center;gap:8px}.raid-top svg{width:20px;height:20px}.modalbox:has(.raid-log){width:min(680px,100%)}.raid-log h3{margin:18px 0 8px;padding-bottom:4px;border-bottom:1px solid var(--line-soft)}.raid-log .needs{margin-top:10px}.raid-row{display:grid;grid-template-columns:62px minmax(0,1fr);gap:12px;margin-top:8px;padding:10px 12px;background:var(--card);border:1px solid var(--line-soft);border-left:4px solid var(--line);border-radius:5px}.raid-row.won{border-left-color:var(--good)}.raid-row.lost{border-left-color:var(--bad)}.raid-row p{margin:4px 0 0}.raid-row button{margin-top:8px}.raid-day{text-align:center}.raid-day b{display:block;font-size:22px;color:var(--num)}.raid-day small{color:var(--muted)}.raid-mark{font:bold 13px var(--sans);white-space:nowrap}
.mail-list{display:grid;gap:8px;margin-top:12px}.mail-row{display:grid;grid-template-columns:44px minmax(0,1fr) auto;gap:12px;align-items:center;width:100%;padding:10px 13px;text-align:left;color:var(--ink);background:var(--card);border:1px solid var(--line-soft);border-radius:6px;box-shadow:none;text-shadow:none;font:14px/1.35 var(--sans)}.mail-row .seal{display:grid;place-items:center;width:42px;height:42px;border-radius:50%;color:#fff;background:#9c8b6c}.mail-row b,.mail-row small{display:block}.mail-row b{font:16px Georgia}.mail-row p{margin:2px 0 0;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;color:var(--muted)}.mail-row.new{border:2px solid #a63420;background:#fff3cc}.mail-row.new b{font-weight:bold}.mail-row.new .seal{background:#a63420}
/* Kis arckép a szolgálatban lévőknél, a kártya jobb oldalán. */
.with-face{display:flex;gap:12px;align-items:flex-start}.with-face>div{flex:1;min-width:0}.with-face>.face{width:88px;height:96px}.with-face.small>.face{width:66px;height:72px}.with-face p:first-child{margin-top:0}
.study-run{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:10px;margin-top:12px}.study-run>div{display:grid;gap:6px;align-content:start;padding:11px 13px;background:var(--card);border:1px solid var(--line-soft);border-radius:6px}.study-run>.idle{border-style:dashed;background:none}.study-run .run-head{display:flex;gap:9px;align-items:center}.study-run .run-head svg{flex:none;width:30px;height:30px;color:#2f6d9e}.study-run .run-head img{flex:none;width:36px;height:36px;object-fit:contain}
.fit-list{display:grid;gap:9px;margin-top:7px}.forge-way.fits{grid-column:1/-1}.fit-list>div{display:grid;grid-template-columns:minmax(150px,1fr) 2fr;gap:6px 14px;align-items:center;padding-top:8px;border-top:1px solid var(--line-soft)}.fit-list b{display:block}
@media(max-width:760px){.forge-card{grid-template-columns:1fr}}@media(max-width:520px){.forge-ways,.fit-list>div{grid-template-columns:1fr}.forge-ladders{grid-template-columns:1fr}.forge-kinds button{width:calc(33.3% - 5px)}}
/* Keskeny táborképen a középső felirat egy sorral lejjebb kerül, hogy a három ne érjen össze. */
@container (max-width:500px){.hotspot.spot-command span{top:calc(100% + 17px)}}
</style></head><body>
<!-- [IKONOK] Egységes rajzkészlet; a JavaScript az ic('név') segéddel illeszti be. -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
<symbol id="i-city" viewBox="0 0 48 40"><path d="M4 15 24 3l20 12z" fill="#b5502f" stroke="#4a1f10" stroke-width="1.500" stroke-linejoin="round"/><path d="M7 15h34v3H7zM5 34h38v4H5z" fill="#f3e6c4" stroke="#6b4a22"/><path d="M9 18h5v16H9zM17.500 18h5v16h-5zM26 18h5v16h-5zM34 18h5v16h-5z" fill="#fff7e0" stroke="#8a6a3a"/></symbol>
<symbol id="i-gold" viewBox="0 0 24 24"><image href="assets/icon_money.webp" width="24" height="24"/></symbol>
<symbol id="i-csp" viewBox="0 0 24 24"><path d="M12 1.500l3 6.700 7.300.7-5.500 4.800 1.700 7.200L12 17.100l-6.500 3.800 1.700-7.200L1.700 8.900 9 8.200z" fill="#7fc0d8" stroke="#1f4b60" stroke-linejoin="round"/><path d="M12 5.500l1.800 4 4.300.5-3.200 2.800" fill="none" stroke="#d9f2fb" stroke-width="1.300"/></symbol>
<symbol id="i-supply" viewBox="0 0 24 24"><path d="M2 8l10 3 10-3v10l-10 4-10-4z" fill="#a8632f" stroke="#3d2113" stroke-linejoin="round"/><path d="M12 11v11l10-4V8z" fill="#7c4524"/><path d="M5 8c-1-4 3-5 5-4 1-3 6-2 6 0 3 0 4 2 3 4l-7 2z" fill="#e6b968" stroke="#3d2113" stroke-linejoin="round"/><path d="M2 13l10 3 10-3" fill="none" stroke="#3d2113"/></symbol>
<symbol id="i-pay" viewBox="0 0 24 24"><image href="assets/item_helmet_1.webp" width="24" height="24"/></symbol>
<symbol id="i-raid" viewBox="0 0 24 24"><path d="M3 2c4 6 9 11 17 17l1.500 3-3.500-1C10 16 5 10 3 2z" fill="#d8dde0" stroke="#3b4252" stroke-linejoin="round"/><path d="M21 2c-4 6-9 11-17 17l-1.500 3 3.500-1C14 16 19 10 21 2z" fill="#eef1f3" stroke="#3b4252" stroke-linejoin="round"/><path d="M4 16l4 4M20 16l-4 4" stroke="#c78a2e" stroke-width="2.200" stroke-linecap="round"/></symbol>
<symbol id="i-day" viewBox="0 0 24 24"><g stroke="#e8a51e" stroke-width="2.200" stroke-linecap="round"><path d="M12 1.500v3M12 19.500v3M1.500 12h3M19.500 12h3M4.600 4.600l2 2M17.400 17.400l2 2M4.600 19.400l2-2M17.400 6.600l2-2"/></g><circle cx="12" cy="12" r="5.500" fill="#ffd766" stroke="#a86c12"/></symbol>
<symbol id="i-strength" viewBox="0 0 24 24"><path d="M20.500 2 22 3.500 11 16l-3-3z" fill="#c9d1db" stroke="#3b4252" stroke-linejoin="round"/><path d="M5 12l7 7-1.500 1.500-3-2L4 22l-2-2 3.500-3.500-2-3z" fill="#c78a2e" stroke="#4a2a10" stroke-linejoin="round"/></symbol>
<symbol id="i-constitution" viewBox="0 0 24 24"><path d="M12 21C4 15 1.500 11 2.500 7 4 3 9 2.500 12 7c3-4.500 8-4 9.500 0 1 4-1.500 8-9.500 14z" fill="#b8371f" stroke="#5a140a"/></symbol>
<symbol id="i-dexterity" viewBox="0 0 24 24"><path d="M6 2c11 3 13 9 13 10s-2 7-13 10" fill="none" stroke="#7c4524" stroke-width="2.600"/><path d="M6 2v20" stroke="#8a7a60"/><path d="M2 12h17" stroke="#4a3522" stroke-width="1.700"/><path d="M17 8.500 23 12l-6 3.500z" fill="#5d6880"/></symbol>
<symbol id="i-intelligence" viewBox="0 0 24 24"><path d="M5 3h13v15H5z" fill="#f3e2b6" stroke="#6b4a22"/><path d="M3 3a2 2 0 0 1 4 0v2H3zM20 21a2 2 0 0 1-4 0v-2h4zM16 21H6a2 2 0 0 1-2-2" fill="#d9bd80" stroke="#6b4a22"/><path d="M8 8h7M8 11h7M8 14h5" stroke="#6b4a22" stroke-width="1.300"/></symbol>
<symbol id="i-lock" viewBox="0 0 24 24"><path d="M7 11V7.500a5 5 0 0 1 10 0V11" fill="none" stroke="#5d3a08" stroke-width="5"/><path d="M7 11V7.500a5 5 0 0 1 10 0V11" fill="none" stroke="#d8dde0" stroke-width="2.400"/><rect x="3.500" y="10.500" width="17" height="12" rx="2" fill="#e2a93b" stroke="#5d3a08" stroke-width="1.500"/><path d="M12 14.500a1.700 1.700 0 0 1 1 3l.6 2.500h-3.200l.6-2.500a1.700 1.700 0 0 1 1-3z" fill="#4a2a10"/></symbol>
<symbol id="i-defense" viewBox="0 0 24 24"><path d="M4 3q8 3 16 0v9q-1 7-8 10-7-3-8-10z" fill="#a63420" stroke="#e0b565" stroke-width="1.800"/><circle cx="12" cy="11" r="2.600" fill="#e0b565"/></symbol>
</defs></svg>
<!-- [FELSŐ SÁV] Játék neve, játéknap, arany, CSP, ellátmány, zsold és a fiókoldal. -->
<header><button id="mailBtn" class="mail-btn" type="button" title="Levelek" aria-label="Levelek" onclick="go('letters')"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="1.500" fill="#f3e2b6" stroke="#5d3a08" stroke-width="1.400"/><path d="m2.500 6 9.500 7.500L21.500 6" fill="none" stroke="#5d3a08" stroke-width="1.400"/><circle cx="12" cy="13" r="3" fill="#b8371f" stroke="#5a140a"/></svg><i id="mailCount" hidden></i></button><div class="brand">CARRON FÖLDJE</div><?php if(auth_is_admin()): ?><label class="admin-toggle"><input id="adminMode" type="checkbox" <?= auth_admin_mode() ? 'checked' : '' ?>><span>Admin mód</span></label><?php endif; ?><div class="stats"><button class="res" type="button" id="dayBox" title="Eltelt játéknapok"><span class="coin"><svg class="ic"><use href="#i-day"/></svg></span><span class="val"><b id="day">0</b>.<span class="long"> nap</span> · <b id="season"></b><span class="cal" id="calendar"></span></span></button><button id="payBox" class="res" type="button" title="Kötelező heti zsold: pénz és ellátmány"><span class="coin"><svg class="ic"><use href="#i-pay"/></svg></span><span class="val" id="payText"></span></button><button id="raidBox" class="res raid" type="button" hidden title="Barbár betörés közeledik. Kattints a védelemért."><span class="coin"><svg class="ic"><use href="#i-raid"/></svg></span><span class="val" id="raidText"></span></button><span class="res" title="Pénz: 100 ezüst ér 1 aranyat. Zsoldra, kereskedésre, tartozásra"><span class="coin"><svg class="ic"><use href="#i-gold"/></svg></span><span class="val"><b id="gold">0</b></span></span><span class="res" title="Ellátmány: zsoldnapkor fogy, télen több"><span class="coin"><svg class="ic"><use href="#i-supply"/></svg></span><span class="val"><b id="supply">0</b><span class="unit"> láda</span></span></span><span class="res" id="cspBox"><span class="coin"><svg class="ic"><use href="#i-csp"/></svg></span><span class="val"><b id="csp">0</b><span class="unit"> CSP</span></span></span><a class="account-link" href="auth/index.php" title="Fiók és kijelentkezés">Fiók</a></div></header>
<!-- [NAVIGÁCIÓ] A data-page értékek a JavaScript PAGES táblájához tartoznak. Mobilon a képernyő aljára kerül. -->
<nav aria-label="Főmenü"><button data-page="camp"><svg viewBox="0 0 24 24"><path d="M3 20 12 4l9 16zM12 4v3M9 20l3-6 3 6"/></svg>Helyőrség</button><button data-page="officers"><svg viewBox="0 0 24 24"><path d="M12 3 5 6v6c0 4.500 3 7.500 7 9 4-1.500 7-4.500 7-9V6zM8.500 11l3.500-2.500 3.500 2.500M8.500 15l3.500-2.500 3.500 2.500"/></svg>Tisztikar</button><button data-page="map2"><svg viewBox="0 0 24 24"><path d="m3 6 6-2 6 2 6-2v14l-6 2-6-2-6 2zM9 4v14M15 6v14"/></svg>Térkép</button><button data-page="quests"><svg viewBox="0 0 24 24"><path d="M5 4h14v16H5zM8 8h5M8 12h8M8 16h4M14 16l1.500 1.500L19 14"/></svg>Küldetések</button><button data-page="diplomacy"><svg viewBox="0 0 24 24"><path d="M6 3h11v15a3 3 0 0 1-3 3H5a3 3 0 0 0 3-3V5a2 2 0 0 0-4 0v2h4M11 8h3M11 12h3"/></svg>Diplomácia</button><button data-page="campaign"><svg viewBox="0 0 24 24"><path d="m4 4 12 12M20 4 8 16M14 18l4-4M6 14l4 4M17 17l3 3M7 17l-3 3"/></svg>Hadjáratok</button><?php if(auth_admin_mode()): ?><button data-page="developer"><svg viewBox="0 0 24 24"><path d="M14 6a4 4 0 0 1 5 5l-9 9-5-5 9-9zM5 15l4 4"/></svg>Fejlesztői</button><?php endif; ?></nav>
<main><div class="heading"><h2 id="title">A helyőrség</h2><span class="sub" id="dateLine" title="A játék naptára"></span></div><section id="view"><p class="notice">A helyőrség betöltése…</p></section></main>
<div id="modal" class="modal" role="dialog" aria-modal="true" hidden></div><div id="tip" role="tooltip" hidden></div><div id="toasts" role="status" aria-live="polite"></div>
<script src="assets/world-map.js?v=<?= (int) @filemtime(__DIR__ . '/assets/world-map.js') ?>"></script>
<script>
// ================================================================
// [JAVASCRIPT – FELÜLET]
// S = a szervertől kapott teljes játékállapot; S.rules = az auth/lib/game-rules.php számai.
// Minden oldal egy függvény, amely a #view tartalmát rajzolja ki (lásd PAGES).
// ================================================================
let S=null,page='camp',skew=0,busyRequest=false;
const $=s=>document.querySelector(s),asset=n=>'assets/'+n;
const STATS={strength:'Erő',constitution:'Alkat',dexterity:'Ügyesség',intelligence:'Intelligencia'};
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

// [IDŐ] A szerver UTC-ben tárolja a játékidőt; a felületen a játékos helyi ideje és a hátralévő idő látszik.
const stamp=s=>Date.parse(String(s).replace(' ','T')+'Z');
const simNow=()=>Date.now()+skew;
function gameTime(s){if(!s)return '';const d=new Date(stamp(s));return isNaN(d)?esc(s):esc(d.toLocaleString('hu-HU',{month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'}))}
function leftText(until){const m=Math.ceil((stamp(until)-simNow())/60000);if(m<=0)return 'most';const d=Math.floor(m/1440),h=Math.floor(m%1440/60);return d?`${d} nap${h?` ${h} óra`:''}`:h?`${h} óra ${m%60} perc`:`${m} perc`}
const timer=until=>until?`<span class="timer" data-until="${esc(until)}" title="${gameTime(until)}">${leftText(until)}</span>`:'';

// [SZERVERKAPCSOLAT]
async function readJson(r){let j;try{j=JSON.parse(await r.text())}catch(e){throw Error('A szerver érthetetlen választ adott. Próbáld újra, vagy nézd meg a PHP hibanaplóját.')}
 if(r.status===401){location.href='auth/index.php?view=login';throw Error('Újra be kell jelentkezned.')}
 if(!r.ok||j.error)throw Error(j.error||'Ismeretlen hiba történt.');return j}
async function api(action,data={}){const f=new FormData();f.append('action',action);f.append('csrf',$('meta[name=csrf-token]').content);Object.entries(data).forEach(([k,v])=>f.append(k,v));
 let r;try{r=await fetch('?api=1',{method:'POST',body:f,credentials:'same-origin'})}catch(e){throw Error('Nincs kapcsolat a szerverrel.')}return readJson(r)}
/** Művelet küldése, üzenet, majd frissítés. Amíg fut, a második kattintás nem indul el. */
async function doAct(action,data={},after){if(busyRequest)return;busyRequest=true;try{const r=await api(action,data);const last=planLast();if(r.message&&action!=='plan_copy')toast(r.message);await refresh();after?.(r);if(PLAN_ACTIONS.includes(action)&&planLast()>last)planFound(last);return r}catch(e){toast(e.message,true)}finally{busyRequest=false}}
async function refresh(){let r;try{r=await fetch('?api=1&action=state',{cache:'no-store'})}catch(e){throw Error('Nincs kapcsolat a szerverrel.')}
 const data=await readJson(r),known=S?Math.max(0,...S.events.map(e=>+e.id)):null;S=data;skew=stamp(S.state.sim_time)-Date.now();
 $('#csp').textContent=S.state.csp;$('#gold').innerHTML=money(S.state.gold);$('#day').textContent=S.state.day_counter;$('#season').textContent=S.season.name;$('#calendar').textContent=' · '+S.state.date.replace(/^Kr\. u\. \d+\. /,'');const wage=S.wage,food=+S.state.supply_need,crates=+itemBySlug('supplies').qty;$('#supply').textContent=crates;$('#payText').innerHTML=`<b>${money(wage)}</b><span class="unit"> + ${food} láda</span><span class="long"> · ${timer(S.state.next_payday_at)}</span>`;$('#payBox').classList.toggle('short',+S.state.gold<wage||crates<food);$('#dateLine').textContent=`${S.state.date} · ${S.season.name}`;$('#dateLine').title=S.season.text;$('#dayBox').title=`Eltelt játéknapok. ${S.state.date}, ${S.season.name.toLowerCase()}.`;$('#dayBox').onclick=openSeason;const raid=S.raid.coming;$('#raidBox').hidden=!raid;$('#raidText').innerHTML=raid?`<b>Betörés</b><span class="unit"> · ${raid.demo?'egy portyázó':raid.strength+' harcos'}</span> · ${timer(raid.arrive_at)}`:'';$('#raidBox').onclick=()=>go('defence');navBadges();const mail=S.letters.filter(l=>!+l.seen).length;$('#mailCount').hidden=!mail;$('#mailCount').textContent=mail;$('#mailBtn').classList.toggle('fresh',mail>0);$('#mailBtn').title=mail?`${mail} olvasatlan levél`:'Levelek';$('#payBox').onclick=()=>go('barracks');$('#cspBox').title=`Cselekvési pont. Naponta +${S.rules.cspPerDay+(S.bonus.csp||0)}, legfeljebb ${S.rules.cspMax+(S.bonus.cspmax||0)}. Következő: ${gameTime(S.state.next_day_at)}`;
 render();setTimeout(showUnlocks,350);if(known!==null)S.events.filter(e=>+e.id>known&&!e.message.startsWith('Megnyílt:')&&!e.message.startsWith('Végigjárt ösvény:')).slice(0,3).reverse().forEach(e=>toast(e.message,e.kind==='warning'))}
const PLAN_ACTIONS=['plan_copy','quest_claim','urgent_help','saga_choose'],planLast=()=>Math.max(0,...(S?.planLog.list||[]).map(x=>x.id)),planNew=()=>shut('smithy')?[]:S.planLog.list.filter(x=>x.id>S.planLog.seen&&S.rules.smith.plans[x.plan]);
/** Mire jó egy tervrajz, és mi hiányzik még hozzá. Kész rajznál a teendőt is megmondja. */
function planUse(k){
 const R=S.rules.smith,p=R.plans[k],n=planPages(k),tab=R.bases[p.base].tab,lv=R.colors[p.color].level;
 if(n<p.pages)return `Még ${p.pages-n} lap hiányzik belőle. Ha mind megvan, ${colorName(p.color)} fényűre fejlesztheted ezt: ${tab}.`;
 return `A rajz teljes. Mostantól ${colorName(p.color)} fényűre fejlesztheted ezt: ${tab}.${smithLevel()<lv?` Ehhez még ${lv}. szintű Kovácsműhely kell, a tiéd ${smithLevel()}. szintű.`:''}`
}
/** Megnyitja a műhelyt ott, ahol a rajzot használni lehet. */
function planGo(k){const p=S.rules.smith.plans[k],g=S.rules.smith.bases[p.base].group;closeModal();smithTab='upgrade';smithGroup=g;forgeTab=p.base;page==='smithy'?render():go('smithy')}
function planNotes(){closeModal();smithTab='plans';page==='smithy'?render():go('smithy')}
/** Ablak minden frissen szerzett lapról: mi az, hány lap van meg, honnan jött, mire jó. */
function planFound(after){
 const R=S.rules.smith,l=S.planLog.list.filter(x=>x.id>after&&R.plans[x.plan]);if(!l.length)return;const x=l[l.length-1],p=R.plans[x.plan],done=planPages(x.plan)>=p.pages;
 openModal(`<div class="unlock plan-found"><div class="eyebrow">${done?'TERVRAJZ KÉSZ':'ÚJ TERVLAP'}</div><img src="${asset(gearImage(p.base,p.color))}" alt=""><h2>${esc(p.name)}</h2><div class="plan-pages" role="img" aria-label="${x.have} lap a ${p.pages} közül">${Array.from({length:p.pages},(_,i)=>`<i class="${i<x.have?'on':''} ${i===x.have-1?'fresh':''}"></i>`).join('')}<b>${x.have}/${p.pages} lap</b></div><p>${planUse(x.plan)}</p><p class="sub">Innen kaptátok: ${esc(x.from)}. ${done?'Ebből a rajzból több lap már nem kerül elő.':'Legközelebb egy másik lapja vagy egy másik rajz kerül elő.'}</p></div><div class="btnrow">${done?`<button class="primary" onclick="planGo('${x.plan}')">Fejlesztés a műhelyben</button>`:''}<button class="${done?'':'primary'}" onclick="planNotes()">Megnézem a tervrajzok között</button><button onclick="closeModal()">Bezárás</button></div>`)
}
function toast(t,error=false){const d=document.createElement('div');d.className='toast'+(error?' error':'');d.textContent=t;$('#toasts').append(d);while($('#toasts').children.length>4)$('#toasts').firstChild.remove();setTimeout(()=>d.remove(),error?6000:4200)}
function openModal(html){const m=$('#modal');m.innerHTML=`<div class="modalbox">${html}</div>`;m.hidden=false;m.querySelector('select,input,button')?.focus({preventScroll:true})}
/** Megerősítés játékbeli ablakban a böngésző confirm() ablaka helyett. Az Esc, a háttér és a Mégse is visszalép; alapból a Mégse van kijelölve. */
let askRun=null;
function ask(title,text,yes,run,danger=false){openModal(`<div class="ask"><div class="eyebrow">MEGERŐSÍTÉS</div><h2>${title}</h2><p>${text}</p><div class="btnrow"><button class="${danger?'danger':'primary'}" onclick="askYes()">${yes}</button><button id="askNo" onclick="closeModal()">Mégse</button></div></div>`);askRun=run;$('#askNo').focus()}
function askYes(){const run=askRun;askRun=null;closeModal();run?.()}
function closeModal(){$('#modal').hidden=true;$('#modal').innerHTML='';setTimeout(showUnlocks,60)}

// [KÖZÖS SEGÉDEK]
const ic=id=>`<svg class="ic" aria-hidden="true"><use href="#i-${id}"/></svg>`,COIN='<img class="purse" src="assets/icon_money.webp" alt="Pénz:">';
const back=()=>`<div class="back"><button onclick="go('camp')">← Vissza a helyőrséghez</button></div>`;
const squadName=n=>S.squads.find(s=>+s.squad===+n)?.name||'Szakasz';
const homeSoldiers=()=>S.soldiers.filter(s=>!s.busy);
/** Aki a falakon kívülre is küldhető: a Helyőrség (0. alakulat) emberei mindig itthon maradnak. */
const roadSoldiers=()=>homeSoldiers().filter(s=>+s.squad!==0);
const readySquads=()=>S.squads.filter(s=>+s.squad!==0&&+s.available_count>=4&&!+s.road_count);
const squadPower=n=>S.soldiers.filter(s=>+s.squad===+n&&(!s.busy||S.squads.some(q=>+q.squad===+n&&+q.road_count))).reduce((a,s)=>a+s.power,0);
/** Málhás ló: gazdátlan, itthon van, és nem fáradt. A lovasok saját lova magától megy a gazdájával. */
const ownHorses=men=>men.filter(s=>s.horse?.fit).length,squadMen=n=>homeSoldiers().filter(s=>+s.squad===+n),horseRoom=men=>Math.max(0,horseLimit(men.length)-ownHorses(men));
/** A ló képe a neve szerint; ismeretlen névnél a név betűi döntenek, így mindig ugyanaz marad. */
const HORSE_COATS={Vihar:'dapple',Fakó:'palomino',Szellő:'grey',Bajnok:'bay',Csillag:'black',Villám:'grey',Parázs:'chestnut',Holló:'black',Sólyom:'dapple',Deres:'dapple',Ráró:'bay',Táltos:'palomino',Pejkó:'bay',Szikra:'chestnut',Zivatar:'black',Bíbor:'chestnut',Hajnal:'palomino'};
const horsePic=h=>{const list=['bay','black','chestnut','dapple','grey','palomino'];return `<img src="${asset(`horse_${HORSE_COATS[h.name.split(' ')[0]]||list[[...h.name].reduce((a,c)=>a+c.charCodeAt(0),0)%6]}.webp`)}" alt="">`};
const unitIcon=s=>S.rules.units[s.class].icon+(s.horse&&s.class!=='Eques'?'♞':'');
/** Amit a kipihent ló hozzáad a gazdája attribútumaihoz. */
const horseGives=(s,k)=>s.horse?.fit?+(S.rules.mounted[k]||0):0;
/** Hely a katonánál: ugyanaz a számítás, mint a szerveren (game-units.php). */
const carries=(id,slug)=>S.gear.filter(g=>+g.soldier_id===+id&&g.slug===slug).reduce((a,g)=>a+ +g.qty,0);
const loadRoom=(s,slug)=>['helmet','shield','bow'].includes(itemBySlug(slug).category)||s.load<S.rules.carryMax&&!(S.rules.loadSingle.includes(slug)&&carries(s.id,slug));
const backpackExtra=men=>S.rules.backpack.extra*Math.min(S.rules.backpack.max,men.reduce((a,s)=>a+carries(s.id,'backpack'),0));
const relicSum=k=>S.relicList.reduce((a,r)=>a+(r.found&&r.slot?+(r.effect[k]||0):0),0);
const readyHorses=()=>S.horses.filter(h=>!h.soldier_id&&h.status==='szabad'&&+h.condition>=S.rules.horseMin);
const itemBySlug=slug=>S.items.find(i=>i.slug===slug)||{qty:0};
const used=()=>S.items.reduce((a,i)=>a+Number(i.qty),0);
const bar=(pct,low=false)=>`<div class="bar ${low?'low':''}"><i style="width:${Math.max(0,Math.min(100,pct))}%"></i></div>`;
/** Tizedes szám magyarul, legfeljebb két jeggyel; a signed előjellel írja ki. */
const dec=n=>String(Math.round(n*100)/100).replace('.',',').replace('-','−'),signed=n=>(n>0?'+':'')+dec(n);
const bonusText=b=>[[b.strength,'erő'],[b.defense,'védelem'],[b.speed,'ügyesség'],[b.hp,'életerő'],[b.crit,'% kritikus találat'],[b.block,'% blokkolás']].filter(x=>x[0]).map(x=>`${signed(+x[0])}${x[1][0]==='%'?'':' '}${x[1]}`).join(' · ');
/** Pénz: a szerver mindent ezüstben tárol, 100 ezüst = 1 arany. A moneyText szavakkal, a money érmékkel írja ki. */
const moneyParts=n=>{const a=Math.abs(+n||0);return [+n<0?'−':'',Math.floor(a/100),a%100]};
const moneyText=n=>{const [m,g,s]=moneyParts(n);return m+[g?g+' arany':'',s||!g?s+' ezüst':''].filter(Boolean).join(' ')};
const money=(n,sign='')=>{const [m,g,s]=moneyParts(n);return `<span class="money" title="${moneyText(n)}">${sign}${m}${g?`${g}<i class="aur"></i>`:''}${s||!g?`${s}<i class="arg"></i>`:''}</span>`};
const moneyRange=([a,b])=>`<span class="money">${a}–${b}<i class="arg"></i></span>`;
const squadOptions=()=>readySquads().map(s=>`<option value="${s.squad}">${esc(s.name)} · ${s.available_count} katona · harcérték ${squadPower(s.squad)}</option>`).join('');
/** Hexa megmutatása a világtérképen. */
function showHex(q,r){const x=Math.sqrt(3)*HEX*(q-mapHome.q+(r-mapHome.r)/2),y=1.5*HEX*(r-mapHome.r);mapSelected={q,r};mapView={zoom:2.1,x:x*Math.cos(MAP_YAW)-y*Math.sin(MAP_YAW),y:x*Math.sin(MAP_YAW)+y*Math.cos(MAP_YAW)};go('map2')}
/** Csíkos munka: a gomb egy CSP-t fizet be, a csíkok mutatják, hol tart. A félbehagyott munka megmarad. */
const paidFor=job=>+(S.progress[job]||0),freeJob=job=>S.mapAdmin&&/^(build|craft|forge|drill|recruit|training|style|study|depot):/.test(job),fromStore=(job,ok)=>ok||paidFor(job)>0||freeJob(job);
const stepBar=(job,cost)=>{const n=Math.min(cost,paidFor(job));return cost?`<div class="steps" role="img" aria-label="${n} / ${cost} CSP befizetve" title="${n} / ${cost} CSP befizetve">${`<i class="on"></i>`.repeat(n)}${'<i></i>'.repeat(cost-n)}</div>`:''};
const stepButton=(job,cost,label,action,off=false,small=false)=>{const n=paidFor(job);if(freeJob(job)){cost=0;label+=' <small style="color:inherit">(ingyenes)</small>'}return `<div class="step-job ${small?'compact':''}">${stepBar(job,cost)}<button id="job-${job.replace(/:/g,'-')}" class="primary ${small?'small':''}" onclick="${action}" ${off||cost&&+S.state.csp<1?'disabled':''}>${label}${cost?` · 1 CSP <small style="color:inherit">(${n}/${cost})</small>`:''}</button></div>`};
const nextCsp=()=>`Az új CSP ${timer(S.state.next_day_at)} múlva érkezik.`;

// [HELYŐRSÉG KÉPERNYŐ] Az épületek helye a camp_ground.webp (1220×752) képpontjaiban: [balról, fentről, szélesség]. Köréje a camp_field_N.webp kerül (1360×892), körben 70 képponttal nagyobb; N az árok szintje (a vizes ároké: moat).
const CAMP_SPOTS={barracks:[100,84,70],smithy:[570,92,145],command:[776,92,145],build:[956,95,145],store:[970,284,135],training:[100,490,218],hospital:[480,500,165],stable:[890,555,215],research:[440,268,150],defence:[32,281,64]};
// Szabadon hagyott hely a későbbi, kétszer ekkora képeknek: raktár [850,230,270], kórház [400,410,330], istálló [700,465,420].
/** Lakósátrak: a laktanya minden szintje egy újabb sátor, két sorban, legfeljebb tizenkettő. */
const CAMP_TENTS=[...Array(12)].map((_,i)=>[100+i%6*80,i<6?84:214,70]);
const campAt=([x,y,w])=>`left:${((x+70)/13.6).toFixed(2)}%;top:${((y+70)/8.92).toFixed(2)}%;width:${(w/13.6).toFixed(2)}%`;
/** A megépíthető őrtornyok a camp_ground.webp képpontjaiban, az építés sorrendjében: [kép, közepe x, talpa y, hova épül]. */
const CAMP_TOWERS=[['nw',61,288,'a kapu fölé'],['sw',48,517,'a kapu alá'],['nw',500,88,'az északi falra'],['sw',400,752,'a déli falra'],['ne',770,88,'az északi falra'],['se',770,752,'a déli falra'],['ne',1165,302,'a kapuval szembeni falra'],['se',1173,500,'a kapuval szembeni falra']];
/** Nyílvetők: az első négy a saroktornyokba, a többi az új őrtornyokba kerül. A képen nem látszanak, csak szöveg jelzi őket. */
const BALLISTA_CORNERS=['az északnyugati','az északkeleti','a délnyugati','a délkeleti'];
const ballistaAt=n=>n<4?`${BALLISTA_CORNERS[n]} saroktoronyba`:`${CAMP_TOWERS[n-4][3]} épült őrtoronyba`;
const campTowers=()=>CAMP_TOWERS.slice(0,+S.raid.works.tower).map(([k,x,y])=>`<img class="camp-tower" src="${asset(`camp_tower_${k}.webp`)}" alt="" style="${campAt([x-38,y-(k[0]==='n'?88:85),76])}">`).join('');
function camp(){
 const points=S.soldiers.reduce((a,s)=>a+ +s.unspent_points,0),built=+S.buildings.find(b=>b.building_key==='hospital')?.level>0,spots=[['command','Parancsnoki sátor','camp_command.webp',S.career.letter||S.career.offer?'!':+S.commander.unspent_points],['smithy','Kovácsműhely','smithy_workshop.webp',0],['barracks','Laktanya','camp_barracks.webp',points],['training','Gyakorlótér','camp_training.webp',S.recruit.status==='completed'?'!':0],['stable','Istálló','camp_stable.webp',0],['store','Raktár','camp_store.webp',used()>=+S.state.inventory_capacity?'!':0],['build','Építőudvar','planner_tent.webp',0],['research','Kutatósátor','camp_research.webp',0],...(built?[['hospital','Kórház','hospital_tent.webp',S.wounded.length]]:[]),['defence','Kapu','camp_gate.webp',S.raid.coming?'!':0]];
 const lv=k=>+S.buildings.find(b=>b.building_key===k)?.level,level={command:+S.commander.level,barracks:lv('barracks'),training:lv('training'),stable:lv('stable'),store:lv('warehouse'),hospital:lv('hospital'),smithy:lv('smithy'),research:lv('research')},plot=id=>['stable','smithy','research'].includes(id)&&!level[id];
 const more=(at,p,img,name)=>`<button class="extra-tent" style="${campAt(at)}" onclick="go('${p}')" title="${name}" aria-label="${name} megnyitása"><img src="${asset(img)}" alt=""></button>`;
 const extraTents=CAMP_TENTS.slice(1,Math.max(1,level.barracks)).map(at=>more(at,'barracks','camp_barracks.webp','Laktanya')).join('');
 const wage=S.wage,short=+S.state.gold<wage,away=S.soldiers.filter(s=>['campaign','map_expedition','forest_journey','aid'].includes(missionOf(s.id)?.mission_type)).length;
 view('A helyőrség',`<div class="camp-layout"><div class="camp-wrap"><img class="camp-bg" src="${asset(`camp_field_${[0,1,2,"moat"][Math.min(3,+S.raid.works.ditch)]}.webp`)}" width="1360" height="892" alt="A tábor felülnézetből">${+S.raid.works.abatis?`<img class="camp-fort" src="${asset(`camp_abatis_${Math.min(3,+S.raid.works.abatis)}.webp`)}" alt="" style="left:0;top:0;width:100%">`:''}<img class="camp-fort" src="${asset('camp_ground.webp')}" alt="" style="${campAt([0,0,1220])}">${campTowers()}${extraTents}${spots.map(([id,label,img,badge])=>`<button class="hotspot spot-${id} ${shut(PAGE_LOCK[id])?'closed':plot(id)?'unbuilt':''}" style="${campAt(CAMP_SPOTS[id])}" ${shut(PAGE_LOCK[id])?`data-lock="${PAGE_LOCK[id]}"`:''} onclick="go('${id==='build'?'buildings':id}')"><img src="${asset(img)}" alt="">${shut(PAGE_LOCK[id])?'<svg class="hot-lock" viewBox="0 0 24 24"><use href="#i-lock"/></svg>':''}<span>${label}${level[id]?`<small>${level[id]}. szint</small>`:plot(id)&&!shut(PAGE_LOCK[id])?'<small>építhető</small>':id==='defence'?'<small>védelem</small>':''}</span>${badge&&!shut(PAGE_LOCK[id])?`<i title="Teendő van itt">${badge}</i>`:''}</button>`).join('')}</div>
 <aside class="stack camp-side">${nextLockCard()}<section class="panel"><h3>Helyzetjelentés</h3><div class="status-list">
 <div><span>Évszak</span><b><button class="linkish" onclick="openSeason()">${S.season.name}, még ${S.season.next_in} nap</button></b></div><div><span>Palánk</span><b><button class="linkish" onclick="go('defence')">${S.raid.palisade?S.raid.palisade+'. szint':'nincs'}</button></b></div><div><span>Tornyok</span><b><button class="linkish" onclick="go('defence')">${4+ +S.raid.works.tower} db${+S.raid.works.ballista?` · ${S.raid.works.ballista} nyílvetővel`:''}</button></b></div>
 <div><span>Katonák</span><b>${S.soldiers.length} / ${S.state.soldier_capacity}${away?` · ${away} úton`:''}</b></div>
 <div><span>Raktár</span><b>${used()} / ${S.state.inventory_capacity}</b></div>
 <div><span>Új CSP</span><b>${timer(S.state.next_day_at)} múlva</b></div>
 <div><span>Kórházban</span><b class="${S.wounded.length?'bad':''}">${S.wounded.length||'senki'}</b></div>
 <div><span>Lovak</span><b>${levelOf('stable')?`${S.horses.length} / ${stableCap()}`:'nincs istálló'}</b></div></div>
 ${payBar()}
 ${todos(short,wage,points)}</section>
 <section class="panel">${merchantBox()}</section><section class="panel"><h3>Úton és kiképzésen</h3>${travellers()}</section>
 <section class="panel"><h3>Napló</h3>${S.events.length?`<ul class="events">${S.events.map(e=>`<li class="${esc(e.kind)}"><time>${gameTime(e.at)}</time>${esc(e.message)}</li>`).join('')}</ul>`:'<p class="sub">Itt jelenik meg minden, ami a távollétedben történik: hazatérések, zsoldnapok, lejárt kölcsönök.</p>'}</section></aside></div>`)
}
const roadSeason=k=>{const r=S.rules.routeSeasons[k],pm=n=>(n>0?'+':'−')+Math.abs(n)+'%';return [`több ${{wolf:'farkas',boar:'vaddisznó',fox:'róka'}[r.beast[0]]}`,r.meet&&`találkozás ${pm(r.meet)}`,r.prize&&`lelet ${pm(r.prize)}`,r.supplies&&`ellátmány ${pm(r.supplies)}`,r.gold!==1&&`pénz ${pm(Math.round((r.gold-1)*100))}`].filter(Boolean).join(', ')};
function openSeason(){const R=S.rules,s=S.season;openModal(`<div class="eyebrow">${esc(S.state.date.toUpperCase())}</div><h2>${s.name}</h2><p>${s.text}</p><p class="sub">${s.next_in} nap múlva: ${s.next.toLowerCase()}.</p><table class="deeds seasons"><thead><tr><th>Évszak</th><th>Ellátmányigény</th><th>Földmunka</th><th>Termés fejenként</th><th>Rőzse hetente</th><th>Ösvényeken</th></tr></thead><tbody>${['spring','summer','autumn','winter'].map(k=>{const x=R.seasons[k];return `<tr class="${k===s.key?'now':''}"><td>${x.name}</td><td>${x.need>1?'+'+Math.round((x.need-1)*100)+'%':'átlagos'}</td><td>${x.hours} óra</td><td>${x.yield} láda</td><td>${k==='winter'?Math.ceil(S.soldiers.length/R.winterFire.each)+' köteg':'–'}</td><td>${roadSeason(k)}</td></tr>`}).join('')}</tbody></table><p class="sub">Télen zsoldnaponként minden ${R.winterFire.each} katonára egy köteg rőzse ég el. Ha nincs, legfeljebb ${R.winterFire.morale} morál vész el hetente. Rőzse a raktárban: <b>${itemBySlug('brushwood').qty}</b>.</p><div class="btnrow"><button onclick="closeModal()">Bezárás</button></div>`)}
/** Rövid, helyzettől függő javaslatok, hogy mindig legyen látható következő lépés. */
function todos(short,wage,points){const t=todoList(short,wage,points);return t.length?`<ul class="todo">${t.slice(0,5).join('')}</ul>`:''}
function todoList(short,wage,points){
 const t=[],free=readySquads(),add=(p,text)=>!shut(PAGE_LOCK[p])&&t.push(`<li><button onclick="go('${p}')">${text}</button></li>`);
 if(S.raid.coming)add('defence',S.raid.coming.demo?`Barbár portyázó közeledik: ${timer(S.raid.coming.arrive_at)} múlva ér ide`:`Barbár betörés közeledik: ${S.raid.coming.strength} harcos, ${timer(S.raid.coming.arrive_at)} múlva`);else if(raidNew())add('defence','Csatajelentés a betörésről');
 if(S.raid.camp)t.push(`<li><button onclick="campGo()">A betörők tábora ${S.raid.camp.left?`még ${S.raid.camp.left} napig`:'már csak ma'} a közelben van: üssetek rajtuk</button></li>`);
 if(S.encounters.length)add('forest',S.journey.place==='mountain'?'Szörnyek állják el a felderítők útját':'Állatok állják el a felderítők útját');else if(S.journey.status==='active')add('forest',`${esc(S.route.name)}: ${S.journey.step}/${S.route.csp} állomás`);
 if(+itemBySlug('supplies').qty<+S.state.supply_need)add('map2','Kevés az ellátmány: küldj embert a szomszédos mezőkre');if(S.season.next_need>S.season.need&&S.season.next_in<=21)add('store',`${S.season.next_in} nap múlva tél: készletezz ellátmányt és rőzsét`);if(+itemBySlug('brushwood').qty<+S.state.fire_need)add('map2',`Kevés a rőzse a téli tüzekhez: ${S.state.fire_need} kell, favágásból is jön`);if(S.career.offer&&!shut('career'))add('command',`${S.career.offer[3]==='MEGHÍVÁS'?'Meghívást kaptál':'Házassági ajánlatot kaptál'}, válaszolj rá`);if(S.career.letter&&!shut('career'))add('command','Levél jött Rómából, válaszolj rá');if(!shut('career')&&S.career.rank<S.rules.ranks.length-1&&S.career.fame>=S.rules.ranks[S.career.rank+1].fame)add('command','Elég a hírneved: kérd az előléptetésedet');if(S.requests.some(x=>x.status==='open'))add('diplomacy','Egy szomszéd helyőrség segítséget kér');
 for(const x of planNew().slice(-1))t.push(`<li><button onclick="planNotes()">Új tervlap: ${esc(S.rules.smith.plans[x.plan].name)} (${x.have}/${S.rules.smith.plans[x.plan].pages})</button></li>`);
 if(S.recruit.status==='completed')add('training','Az új harcos kiképzése kész, vedd át');
 if(!shut('research'))levelOf('research')?S.research.run.length<S.research.slots&&add('research',S.research.run.length?'Van még szabad asztal a Kutatósátorban: indíts kutatást':'A Kutatósátorban most nem folyik munka: indíts kutatást'):add('research','Építsd fel a Kutatósátrat');
 if(S.urgent)t.unshift(`<li><button onclick="go('quests')">Sürgős hír: ${esc(S.urgent.title.toLowerCase())} (${esc(S.urgent.name)}), ${timer(S.urgent.until_at)} van hátra</button></li>`);if(S.saga&&!S.saga.wait&&(S.saga.step<0||S.saga.ready||S.saga.end))add('quests',S.saga.step<0?'Új történet vár: '+S.saga.title:'Folytatódik a történet: '+S.saga.title);if(!shut('focus')&&!S.realm.focus.run)t.push(`<li><button onclick="officersTab='goals';go('officers')">Nincs kijelölt cél: döntsd el, mivé legyen a helyőrség</button></li>`);if(!shut('doctrine')&&S.army.xp>=Math.min(...Object.entries(ALL_NODES('doctrines')).filter(([k,d])=>!S.army.doctrines.includes(k)&&!treeBlocked('doctrines',d,S.army.doctrines)).map(([,d])=>d.cost)))t.push(`<li><button onclick="trainingTab='doctrine';go('training')">Új hadi tanítás érhető el: ${S.army.xp} hadsereg-tapasztalat</button></li>`);if(S.talentPoints)add('command',`${S.talentPoints} elkölthető képességpontod van`);
 S.quests.filter(q=>q.done).forEach(q=>add('quests',`Küldetés kész: ${esc(q.title)}. Vedd át a jutalmat`));if(S.quests.some(q=>q.status==='offered'&&!q.lock)&&!S.quests.some(q=>q.status==='accepted'))add('quests','Róma küldetéseket kínál: fogadj el egyet');
 if(!shut('stable')&&!levelOf('stable'))add('stable','Építsd fel az istállót: két lovat kapsz bele');if(!shut('stable')&&levelOf('stable')&&S.horses.length>=+S.state.horse_care&&!S.grooms.length&&!S.trainings.some(t=>t.kind==='groom'))add('training','Lovász nélkül nem fér el több ló: képezz egyet');if(!shut('smithy')&&!levelOf('smithy'))add('smithy','Építsd fel a kovácsműhelyt');if(!shut('leader')&&+S.state.leader_count<+S.state.leader_limit&&S.soldiers.some(s=>!+s.leader&&+s.level>=S.rules.trainings.leader.level))add('training','Van vezetőnek való katonád: képezd ki a Gyakorlótéren');
 if(S.wounded.length&&!S.hospital.beds)add('buildings','Sebesültjeid vannak: építs kórházat');
 if(points)add('barracks',`${points} elosztható attribútumpont a laktanyában`);
 if(+S.commander.unspent_points)add('command','A parancsnok szintet lépett: oszd el a pontját');
 if(S.assignments.some(a=>a.status==='at_destination'&&+a.service_days>=S.rules.maxService))add('campaign','Egy hadjárat bevétele már nem nő tovább: hívd haza az egységet');
 if(S.diplomacyMessages.some(m=>m.kind==='loan'&&m.status==='new'))add('diplomacy','Kölcsönajánlat érkezett');
 if(short)add('barracks',`Kevés a pénz a heti zsoldhoz: ${moneyText(wage)} kell`);
 if(free.length&&t.length<4)add('map2',`${esc(free[0].name)} szabad: küldd felderíteni`);
 return t
}
/** [NAPI ÖSSZEFOGLALÓ] Belépéskor egyetlen lapon: mi történt, ki ért haza, és mi a három legfontosabb teendő. */
let digestShown=false;
/** Miből jött össze a változás? Okonként egy sor, a legnagyobbal elöl; ami nincs feljegyezve, az egyéb. */
function flowList(what,total,text,name){const l=Object.entries(S.digest.flow[what]||{}).filter(([,n])=>n).sort((a,b)=>Math.abs(b[1])-Math.abs(a[1])),rest=total-l.reduce((a,[,n])=>a+n,0);if(rest)l.push(['Egyéb',rest]);return l.length?`<div class="flow"><h3>${name}</h3>${l.map(([w,n])=>`<div><span>${esc(w)}</span><b class="${n>0?'good':'bad'}">${n>0?'+':'−'}${text(Math.abs(n))}</b></div>`).join('')}</div>`:''}
function openDigest(){
 const d=S.digest,home=d.events.filter(e=>e.kind==='home'),rest=d.events.filter(e=>e.kind!=='home'),list=(l,max)=>`<ul class="events">${l.slice(-max).map(e=>`<li class="${esc(e.kind)}">${esc(e.message)}</li>`).join('')}</ul>${l.length>max?`<p class="sub">És még ${l.length-max} esemény, a naplóban megtalálod.</p>`:''}`,sign=n=>n>0?'+':n<0?'−':'',points=S.soldiers.reduce((n,s)=>n+ +s.unspent_points,0),t=todoList(+S.state.gold<S.wage,S.wage,points).slice(0,3);
 api('digest_seen').catch(()=>{});
 openModal(`<div class="digest"><div class="eyebrow">${esc(S.state.date.toUpperCase())} · ${d.days===1?'EGY NAP':d.days+' NAP'} TELT EL</div><h2>Mi történt, amíg távol voltál?</h2><div class="digest-sum"><span>${COIN} ${d.gold?`<b class="${d.gold>0?'good':'bad'}">${sign(d.gold)}${moneyText(Math.abs(d.gold))}</b>`:'<b>nem változott</b>'}</span><span>${itemMark('supplies')} <b class="${d.supplies<0?'bad':d.supplies?'good':''}">${d.supplies?sign(d.supplies)+Math.abs(d.supplies)+' láda':'nem változott'}</b></span></div><div class="flows">${flowList('gold',d.gold,moneyText,'Miért változott a pénz?')}${flowList('supplies',d.supplies,n=>n+' láda','Miért változott az ellátmány?')}</div>${rest.length?`<h3>Események</h3>${list(rest,8)}`:''}${home.length?`<h3>Hazaértek</h3>${list(home,6)}`:''}${d.events.length?'':'<p class="sub">Csendes idők voltak, semmi különös nem történt.</p>'}${t.length?`<h3>A legfontosabb teendők</h3><ul class="todo" onclick="if(event.target.closest('button'))closeModal()">${t.join('')}</ul>`:''}<div class="btnrow"><button class="primary" onclick="closeModal()">Lássunk hozzá</button></div></div>`)
}
function travellers(){
 const rows=[...S.mapExpeditions.map(e=>[squadName(e.squad),e.status==='outbound'?'Felderít':'Hazafelé',e.return_at]),...S.assignments.map(a=>[a.soldier_name||a.squad_name,a.status==='at_destination'?`Szolgál: ${a.province_name}`:a.status==='outbound'?`Úton: ${a.province_name}`:`Hazafelé: ${a.province_name}`,a.status==='at_destination'?null:a.status==='outbound'?a.arrival_at:a.return_at])];
 if(S.journey.status==='active')rows.push([squadName(S.journey.squad),S.journey.place==='mountain'?'Hegyi felderítőút':'Erdei felderítőút',null]);
 if(S.recruit.status==='training')rows.push(['Két kiképző','Újoncképzés',S.recruit.finish_at]);
 S.requests.filter(x=>x.status==='working').forEach(x=>rows.push([`${x.qty} katona`,`Kisegít: ${x.name}`,x.return_at]));
 S.workCrews.forEach(w=>rows.push([`${w.men} katona`,{wood:'Favágás',field:'Földmunka',mine:'Bányászat',camp:'Hazafelé a rajtaütésről'}[w.kind],w.return_at]));
 S.trainings.forEach(t=>rows.push([S.soldiers.find(s=>+s.id===+t.soldier_id)?.name,trainName(t.kind),t.finish_at]));
 S.lessons.forEach(l=>rows.push([S.soldiers.find(s=>+s.id===+l.soldier_id)?.name,`Gyakorlás: ${S.rules.styles[l.style].title}`,l.finish_at]));
 return rows.length?`<div class="status-list">${rows.map(r=>`<div><span>${esc(r[0])}<br>${esc(r[1])}</span><b>${r[2]?timer(r[2]):'–'}</b></div>`).join('')}</div>`:'<p class="sub">Mindenki itthon van.</p>'
}

// [PARANCSNOKI SÁTOR] Attribútumok, felszerelés, relikviák. A hatások a szerver valódi képletei.
let commanderTab='story';const WIDE_TABS=['talents','decrees'];
/** A fül neve az oldal függvényétől eltérő: a gombok command tulajdonsága elfedné a command() hívást. */
function openCommanderTab(id){commanderTab=id;render()}
/** A Gyakorlótér Kiképzés füle, a megadott résznél: leader, officer, doctor, groom vagy scholar. */
function schoolGo(part){closeModal();trainingTab='school';page==='training'?render():go('training');setTimeout(()=>$('#school_'+part)?.scrollIntoView({block:'start'}),80)}
const careerBadge=()=>S.career.letter||S.career.offer||S.career.rank<S.rules.ranks.length-1&&S.career.fame>=S.rules.ranks[S.career.rank+1].fame;
const SLOTS=[['head','Fej'],['main_hand','Jobb kéz'],['off_hand','Bal kéz'],['body','Vért'],['feet','Láb'],['ring','Gyűrű'],['accessory','Egyéb']];
function command(){
 const c=S.commander,t=S.commanderTotals,pct=v=>Math.round(v*100)+'%',admin=S.mapAdmin,equipped=new Map(S.commanderEquipment.map(x=>[x.slot,x])),free=+c.unspent_points,leading=S.assignments.find(a=>a.commander_id);
 const tabs=[['story','Karakterlap'+(!shut('career')&&careerBadge()?' (!)':'')],['attributes','Attribútumok'+(free?` (${free})`:'')],['talents','Képességek'+(S.talentPoints?` (${S.talentPoints})`:'')],['relics','Relikviák'],['decrees',(shut('decree')?padlock+' ':'')+'Rendeletek']];
 const content={decrees:()=>shut('decree')?lockCard('decree'):decreeTab(),
 attributes:()=>`<div class="title-row"><h3>Attribútumok</h3><small>${free?`<b class="good">${free} elosztható pont</b>`:`Szintlépéskor kap új pontot: ${c.experience}/${c.need} XP`}</small></div><div class="attribute-grid" style="margin-top:11px">${Object.entries(STATS).map(([k,n])=>`<div class="attribute-card"><div class="title-row"><span>${n}</span>${admin?`<input id="cmd_${k}" type="number" min="0" max="100" value="${c[k]}" aria-label="${n}" oninput="$('#eff_${k}').innerHTML=commanderEffect('${k}',+this.value-${c[k]});this.closest('.attribute-card').querySelector('.bar i').style.width=Math.min(100,${t[k]-c[k]}+ +this.value)+'%'">`:`<span><b>${c[k]}${t[k]>c[k]?`<small class="good"> +${t[k]-c[k]}</small>`:''}</b> ${free?`<button class="plus" onclick="doAct('allocate_commander_point',{stat:'${k}'})" aria-label="${n} növelése">+</button>`:''}</span>`}</div>${bar(t[k])}<small class="effect"><span id="eff_${k}">${commanderEffect(k)}</span><br>${commanderNext(k)}</small></div>`).join('')}</div>${admin?`<button class="primary" style="margin-top:12px" onclick="saveCommander()">Attribútumok mentése (admin)</button>`:'<p class="sub" style="margin-top:12px">XP-t végigjárt ösvényekért, felderítésért, küldetésekért, gyakorlatokért, győzelmekért és vezetett hadjáratokért kap. Az első szintek gyorsan jönnek, később egyre több kell.</p>'}`,
 story:()=>`<div class="grid">${shut('career')?`<div class="card"><small>Rang</small><h4>${esc(S.rules.ranks[S.career.rank].name)}</h4><small>${S.career.fame} hírnév</small></div>`:''}<div class="card"><small>Tapasztalat</small><h4>${c.level}. szint</h4>${bar(c.experience/c.need*100)}<small>${c.experience}/${c.need} XP</small></div><div class="card"><small>Tartózkodás</small><h4>${leading?'Hadjáraton: '+esc(leading.province_name):'A helyőrségben'}</h4></div></div>
 ${shut('career')?'':careerLetters()}
 <h3 style="margin-top:16px">Honnan jött?</h3><div class="storybeat">${esc(c.name)} egy Lugdunum melletti veterántelepen nőtt fel, ahol az apja húsz év szolgálat után kapott földet a császártól. Tizenhét évesen állt be a légióba, és a Rajna menti táborokban tanulta meg, hogy a jól ásott árok több katonát ment meg, mint a jó beszéd.</div><p>Századosként egy téli rajtaütésből hozta haza a teljes egységét. A hír eljutott Rómáig: a szenátus rábízta Avaricum környékét, egy maroknyi katonát és egy félig kész palánkot. A feladat egyszerűen hangzik: tartsa meg a helyőrséget, térképezze fel a vidéket, és neveljen sereget az újoncokból.</p><p>A katonái szerint ritkán emeli fel a hangját, és minden zsoldnapon a sor végére áll. Azt mondja, egy parancsnok akkor egyen, amikor már mindenki más evett.</p>${shut('career')?`<h3 style="margin-top:16px">Karrier Rómában</h3>${lockCard('career')}`:careerPath()}`,
 talents:()=>talentsTab(),

 relics:()=>relicTab()+`${admin?`<h3 style="margin-top:18px">Saját relikvia (admin)</h3>`+[1,2,3].map(n=>{const r=S.relics.find(x=>+x.slot===n)||{};return `<div class="relic"><i>✧</i><div style="flex:1"><label class="field">Név (üresen hagyva törlődik)<input id="relname${n}" maxlength="60" value="${esc(r.relic_name)}"></label><label class="field">Leírás<input id="reldesc${n}" maxlength="200" value="${esc(r.description)}"></label><div class="btnrow"><label class="field">Erő<input id="relstr${n}" type="number" min="0" max="50" value="${r.strength||0}"></label><label class="field">Alkat<input id="reldef${n}" type="number" min="0" max="50" value="${r.defense||0}"></label></div><button onclick="saveRelic(${n})">Mentés</button></div></div>`}).join(''):S.relics.length?S.relics.map(r=>`<div class="relic"><i>✧</i><div><b>${esc(r.relic_name)}</b><p class="sub">${esc(r.description)} ${bonusText({strength:+r.strength,defense:+r.defense,speed:0})}</p></div></div>`).join(''):''}`};
 view('Parancsnoki sátor',`<div class="character-shell"${WIDE_TABS.includes(commanderTab)?' style="grid-template-columns:minmax(0,1fr)"':''}><section class="panel"><div class="character-portrait"><div class="portrait-medallion">${esc(c.name.split(/\s+/).map(w=>w[0]).slice(0,2).join(''))}</div><div><div class="eyebrow">A HELYŐRSÉG PARANCSNOKA</div><h2>${esc(c.name)}</h2><small>${c.age} éves · ${c.level}. szint · ${esc(S.rules.ranks[S.career.rank].name)}</small></div></div><div class="tabs">${tabs.map(([id,l])=>`<button class="${commanderTab===id?'selected':''}" aria-pressed="${commanderTab===id}" onclick="openCommanderTab('${id}')">${l}</button>`).join('')}</div>${content[commanderTab]()}</section>
 ${WIDE_TABS.includes(commanderTab)?'':`<aside class="panel"><h3>Felszerelés</h3>${commanderGear(equipped)}</aside>`}</div>${back()}`)
}
// [FEJLŐDÉSI FA] Közös rajzoló a képességeknek és a kutatásoknak. Az ikonok 24×24-es vonalrajzok.
const GLYPHS={swords:'M4 3l12 12M3 7l4-4M14 17l3-3M16 16l4 4M20 3 8 15M21 7l-4-4M10 17l-3-3M8 16l-4 4',fist:'M6 11V7a1.500 1.500 0 0 1 3 0v3M9 9V5.500a1.500 1.500 0 0 1 3 0V10M12 9V6a1.500 1.500 0 0 1 3 0v4M15 10V7.500a1.500 1.500 0 0 1 3 0V14c0 4-2 6-5 6h-2c-3 0-5-2-6-5l-1-3c0-2 2-2 3-1l2 3',star:'M12 3l2.700 5.900 6.300.7-4.700 4.300 1.300 6.300L12 17l-5.600 3.200 1.300-6.300L3 9.600l6.300-.7z',bow:'M6 3c10 2 14 9 14 9s-4 7-14 9M6 3v18M2 12h15M14 9l3 3-3 3',shield:'M4 4q8 3 16 0v8q-1 7-8 9-7-2-8-9zM12 5v16M4 11h16',wall:'M3 20V9l3-4 3 4v11M9 20V9l3-4 3 4v11M15 20V9l3-4 3 4v11M3 13h18M3 17h18',horse:'M7 21c0-5 1-6 3-8l-4 1-3-3 5-6 3-3 1 3c5 1 8 5 8 11v5M10 8h.01M12 5c3 3 4 6 4 9',heart:'M12 20C5 15 3 11.500 3 8.500 3 5 8 3 12 8c4-5 9-3 9 .5 0 3-2 6.500-9 11.500zM6 12h3l2-3 2 5 1.500-2H18',eye:'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 .01 0zM12 2v2M4 5l1.500 1.500M20 5l-1.500 1.500',tower:'M6 21V9h12v12M4 9V4h3v2h3V4h4v2h3V4h3v5zM10 21v-5h4v5',paw:'M12 12c3 0 5 3 5 5.500S14 20 12 20s-5 0-5-2.500S9 12 12 12zM5 10v1M9 5.500V8M15 5.500V8M19 10v1',bolt:'M13 2 5 13h6l-1 9 9-12h-6z',eagle:'M12 7c-2-3-6-4-10-3 1 5 4 8 8 8l-2 4h8l-2-4c4 0 7-3 8-8-4-1-8 0-10 3zM12 7V4M12 16v5M9 21h6',cross:'M9 3h6v6h6v6h-6v6H9v-6H3V9h6z',laurel:'M12 21C6 20 3 15 4 7M12 21c6-1 9-6 8-14M4 8c2 0 3 1 3 3M4 12c2 0 3.500 1 4 3M7 17c2-1 3 0 4 2M20 8c-2 0-3 1-3 3M20 12c-2 0-3.500 1-4 3M17 17c-2-1-3 0-4 2M12 5v7M9.500 7.500h5',crown:'M3 18 2 7l6 5 4-8 4 8 6-5-1 11zM4 21h16',pot:'M4 10h16l-1.500 9h-13zM2 10h20M9 7c-1-1.500 1-2.500 0-4M14 7c-1-1.500 1-2.500 0-4',axe:'M5 21 15 7M12 4c4-1 8 2 8 7-3 0-5-1-7-3zM10 8l3 3',scales:'M12 3v17M7 21h10M4 6l8-1 8 1M4 6l-2.500 7a3 3 0 0 0 5 0zM20 6l-2.500 7a3 3 0 0 0 5 0z',pick:'M4 21 14 9M5 6c5-4 12-2 15 6-4-3-7-4-9-4-2-1-4-2-6-2z',wheat:'M12 22V6M12 6c-2-1-2-3 0-4 2 1 2 3 0 4zM12 11c-3 0-4-2-4-4 3 0 4 2 4 4zM12 11c3 0 4-2 4-4-3 0-4 2-4 4zM12 16c-3 0-4-2-4-4 3 0 4 2 4 4zM12 16c3 0 4-2 4-4-3 0-4 2-4 4z',crate:'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10M7.500 5l9 4v4',flame:'M12 22c-5 0-7-3-7-7 0-5 5-6 5-12 4 2 5 5 5 7 1-1 1.500-2 1.500-3 2 2 2.500 5 2.500 8 0 4-2 7-7 7zM12 22c-2-1-3-2-3-4s2-3 3-5c1 2 3 3 3 5s-1 3-3 4z',saw:'M3 15 17 4l3 4L8 19zM6 17.500l-1 2M9 16l0 3M12 13.500l.5 3M15 11l.7 3M17 4l3-1 2 3-2 2',hands:'M2 8l4-2 5 2 3-1 8 3v6l-3 1-5 4-4-2-5-4-3 .5zM11 8l-3 4c1 1.500 3 1 4-1l5 5M13 18l2 1',ham:'M8 16c-3-4-1-11 5-12s9 4 7 9-8 6-12 3zM8 16l-4 4M3 18l3 3M14 8a2 2 0 1 0 .01 0',cart:'M2 6h3l2 9h12l2-7H6M9 20a1.700 1.700 0 1 0 .01 0M17 20a1.700 1.700 0 1 0 .01 0',coins:'M9 5c4 0 7 1 7 2.500S13 10 9 10 2 9 2 7.500 5 5 9 5zM2 7.500v8C2 17 5 18 9 18M16 7.500V11M15 11c4 0 7 1 7 2.500S19 16 15 16s-7-1-7-2.500 3-2.500 7-2.500zM8 13.500v5c0 1.500 3 2.500 7 2.500s7-1 7-2.500v-5M2 11.500c0 1 2 2 5 2.300',scroll:'M6 3h13v13H6zM6 3a2 2 0 0 0-2 2v2h2M19 16v3a2 2 0 0 1-4 0v-1H4a2 2 0 0 0 2 3h11M9 7h7M9 10h7M9 13h4',leaf:'M4 20C4 9 10 4 20 4c0 10-5 16-14 14M4 20c3-6 6-9 11-11',cycle:'M4 11a8 8 0 0 1 14-4l2 2M20 4v5h-5M20 13a8 8 0 0 1-14 4l-2-2M4 20v-5h5',chest:'M3 11c0-4 2-6 5-6h8c3 0 5 2 5 6v8H3zM3 11h18M10 9h4v5h-4z',speech:'M3 4h18v12h-9l-5 5v-5H3zM7 8h10M7 12h6',wing:'M3 6c8-3 14-1 18 3-3 0-4 0-5 1 1 .5 2 1.500 2 3-2-1-3-1-4 0 1 1 1 2 1 3-2-2-4-2-6-2-3 0-5-3-6-8zM15 16c-2 3-5 4-9 5',trumpet:'M3 14 16 5l5 9-15 4zM3 14l3 4M16 5c3 0 6 6 5 9M9 17l1 4h3l-1-5',letter:'M3 5h18v14H3zM3 6l9 7 9-7M3 19l6-8M21 19l-6-8',column:'M4 4h16M6 7h12M5 4l1 3M19 4l-1 3M8 7v11M12 7v11M16 7v11M6 18h12M4 21h16',sun:'M12 7a5 5 0 1 0 .01 0zM12 1.500V4M12 20v2.500M1.500 12H4M20 12h2.500M4.500 4.500l2 2M17.500 17.500l2 2M4.500 19.500l2-2M17.500 6.500l2-2',hourglass:'M6 2h12M6 22h12M7 2v4c0 3 5 4 5 6s-5 3-5 6v4M17 2v4c0 3-5 4-5 6s5 3 5 6v4M9.500 19h5',banner:'M12 2v20M5 5h14v10l-3.500-2L12 15l-3.500-2L5 15zM9 22h6',gate:'M3 21V9l9-6 9 6v12zM8 21v-7a4 4 0 0 1 8 0v7M12 10v11',book:'M12 6c-3-2-6-2-9-2v14c3 0 6 0 9 2 3-2 6-2 9-2V4c-3 0-6 0-9 2zM12 6v14M6 8h3M6 11h3M15 8h3M15 11h3',compass:'M12 2a10 10 0 1 0 .01 0zM15.500 8.500l-2 5-5 2 2-5zM12 2v2.500M12 19.500V22M2 12h2.500M19.500 12H22',boot:'M7 3h7v9l5 3c2 1 2 3 2 5H6V9zM6 17h15M7 7h4M7 11h4',quill:'M20 3C11 3 6 9 6 16l-3 5M6 16c8 1 13-4 14-13M9 13l5-5M12 21h8',map:'M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2zM9 4v14M15 6v14M12 9l.01 0M5 14l2-2M17 11l2 2M19 11l-2 2',bulb:'M9 18h6M10 21h4M9 18c0-3-4-4-4-9a7 7 0 0 1 14 0c0 5-4 6-4 9M12 18v-6M9.500 10l2.500 2 2.500-2',gear:'M12 8a4 4 0 1 0 .01 0zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2M12 5a7 7 0 1 0 .01 0z',hammer:'M4 21 13 10M9 5l5-3 7 7-3 4-3-2-2 1-4-4z'};
const glyph=k=>`<svg class="glyph" viewBox="0 0 24 24" aria-hidden="true"><path d="${GLYPHS[k]||GLYPHS.star}"/></svg>`;
const gainText=(gain,n=1)=>Object.entries(gain||{}).map(([k,v])=>S.rules.bonusText[k].replace('{n}',v*n));
let treeTab={talents:'war',research:'build',doctrines:'line',focuses:'shield'},treePick={talents:'',research:'',doctrines:'',focuses:''};
const ALL_NODES=kind=>Object.assign({},...Object.values(S.rules[kind]).map(b=>b.list));
/** Megnyitható-e a csomópont? Ugyanígy dönt a szerver (game_tree_blocked). Üres szöveg: igen. */
function treeBlocked(kind,node,have){const miss=node.need.filter(k=>!have.includes(k));return !miss.length||!node.all&&miss.length<node.need.length?'':`Előbb kell hozzá: ${miss.map(k=>`<b>${ALL_NODES(kind)[k].name}</b>`).join(node.all?' és ':' vagy ')}.`}
function treeSelect(kind,key){treePick[kind]=key;render()}
function treeBranch(kind,key){treeTab[kind]=key;treePick[kind]='';render()}
/** state(k,node): {on, open, can, run, rank, max}; detail(k,node): a kijelölt csomópont leírása és gombja. */
function treeView(kind,have,state,detail){
 const B=S.rules[kind],tab=treeTab[kind],list=B[tab].list,keys=Object.keys(list),rows=Math.max(...keys.map(k=>list[k].at[1])),H=104,st=Object.fromEntries(keys.map(k=>[k,state(k,list[k])]));
 let pick=treePick[kind];if(!list[pick])pick=treePick[kind]=keys.find(k=>st[k].run)||keys.find(k=>st[k].can)||keys.find(k=>st[k].open&&!st[k].on)||keys[0];
 const leaf=k=>!list[k].all&&!keys.some(n=>list[n].need.includes(k)),x=k=>list[k].at[0]*20-10,y=k=>(list[k].at[1]-1)*H+42;
 return `<div class="tree b-${tab}"><div class="tree-tabs">${Object.entries(B).map(([k,b])=>{const all=Object.entries(b.list).map(([n,t])=>state(n,t)),sum=f=>all.reduce((a,s)=>a+s[f],0);return `<button id="tree-${k}" class="b-${k} ${k===tab?'on':''}" aria-pressed="${k===tab}" onclick="treeBranch('${kind}','${k}')">${b.name}<small>${sum('rank')}/${sum('max')}</small></button>`}).join('')}</div>
 <div class="tree-body"><div class="tree-map" style="height:${rows*H+14}px"><svg viewBox="0 0 100 ${rows*H+14}" preserveAspectRatio="none" aria-hidden="true">${keys.flatMap(k=>list[k].need.map(n=>`<line class="${st[k].on&&have.includes(n)?'lit':have.includes(n)?'near':''}" x1="${x(n)}" y1="${y(n)}" x2="${x(k)}" y2="${y(k)}"/>`)).join('')}</svg>${keys.map(k=>{const t=list[k],s=st[k];return `<button id="node-${k}" class="node ${s.on?'on':s.run?'run':s.open?'open':''} ${s.can?'can':''} ${t.all?'top':leaf(k)?'leaf':''} ${k===pick?'sel':''}" style="left:${x(k)}%;top:${(t.at[1]-1)*H+(t.all?6:12)}px" aria-pressed="${k===pick}" onclick="treeSelect('${kind}','${k}')"><i>${glyph(t.icon)}${s.max>1?`<span class="pips ${s.max>3?'many':''}">${Array.from({length:s.max},(_,i)=>`<b class="${i<s.rank?'on':''}"></b>`).join('')}</span>`:''}</i><span>${t.name}</span></button>`}).join('')}</div>
 <aside class="tree-info"><div>${detail(pick,list[pick])}</div></aside></div>
 <div class="tree-foot"><span><i class="f-on"></i>megvan</span><span><i class="f-open"></i>megnyitható</span><span><i></i>még zárva</span><span>A vonalak mutatják, mi mihez vezet: elég egyetlen odavezető út, a kerek csúcshoz viszont mindegyik kell. A levél alakú képesség zsákutca: nem vezet tovább, de megéri.</span></div></div>`
}
const treeSum=()=>{const l=Object.entries(S.bonus).filter(([k,n])=>n&&S.rules.bonusText[k]);return l.length?`<details class="smith-levels" open><summary>Ami most hat (képességek, kutatások, tanítás, célok, rendeletek)</summary><ul class="tree-sum">${l.map(([k,n])=>`<li>${S.rules.bonusText[k].replace('{n}',n)}</li>`).join('')}</ul></details>`:''};
/** A parancsnok fejlődési fája: négy ág, szintenként két pont. */
function talentsTab(){
 const R=S.rules,have=S.talents,n=S.talentPoints,rank=k=>have.filter(x=>x===k).length,armyCost=(k,t)=>R.talents.war.list[k]?+(R.army.talent[t.at[1]]||0):0;
 const state=(k,t)=>{const r=rank(k),open=!treeBlocked('talents',t,have);return {on:r>0,open,can:open&&n>0&&r<t.max&&(S.mapAdmin||S.army.xp>=armyCost(k,t)),rank:r,max:t.max}};
 const detail=(k,t)=>{const r=rank(k),why=r?'':treeBlocked('talents',t,have),war=armyCost(k,t),short=!S.mapAdmin&&S.army.xp<war;return `<div class="title-row"><span class="badge">${glyph(t.icon)}</span><div><h3>${t.name}</h3><small>${t.max>1?`${r}/${t.max} fokozat`:r?'✓ megtanulva':'egy fokozat'}</small></div></div><p class="lore"><em>${t.text}</em></p>${r?`<p class="gain now"><small>Most ezt adja</small>${[...gainText(t.gain,r),...(r>=t.max?gainText(t.full):[])].join('<br>')}</p>`:''}${r<t.max?`<p class="gain"><small>${r?'A következő fokozattal':'Ezt adja'}</small>${gainText(t.gain,r+1).join('<br>')}</p>`:''}${t.full&&r<t.max?`<p class="gain full"><small>Mesterfok: ráadás, ha mind a ${t.max} fokozat megvan</small>${gainText(t.full).join('<br>')}</p>`:''}${why?`<p>${padlock} ${why}</p>`:r>=t.max?'<p class="good">✓ Ezt már teljesen ismered.</p>':`${war&&!S.mapAdmin?`<div class="needs">${armyChip(war)}</div>`:''}<button id="learn" class="primary wide" onclick="doAct('talent_learn',{talent:'${k}'})" ${n&&!short?'':'disabled'}>${r?'Továbbfejlesztem':'Megtanulom'} · 1 pont</button>${n?'':'<p>Most nincs elkölthető pontod.</p>'}${short?'<p><small>Ehhez csatákban szerzett tapasztalat is kell. <button class="linkish" style="color:#ffe2a0" onclick="armyInfo()">Honnan jön?</button></small></p>':''}`}`};
 return `<div class="title-row"><h3>Fejlődési fa</h3><small>${n?`<b class="good">${n} elkölthető pont</b>`:`A következő szintnél jön új pont: ${S.commander.experience}/${S.commander.need} XP`}</small></div><p class="sub">Szintlépésenként <b>${R.talentPoints} pontot</b> kapsz. Kattints egy négyzetre: itt látod, mit ad, és itt tanulhatod meg. Mindenre nem jut, ezért döntsd el, milyen parancsnok leszel.</p>${treeView('talents',have,state,detail)}${treeSum()}${have.length?`<div class="btnrow"><button class="small" onclick="ask('Újraosztod a képességeket?','Minden pontodat visszakapod, és újra eloszthatod. Ennyibe kerül: ${moneyText(R.talentReset)}.','Újraosztás',()=>doAct('talent_reset'))" ${+S.state.gold<R.talentReset?'disabled':''}>Újraosztás · ${money(R.talentReset)}</button></div>`:''}`
}
// [HADSEREG ÉS JÖVŐ] Hadi tanítás, célok, rendeletek, szakaszminták, beásás, kémek, távolsági ellátás. Szerver: game-army.php, game-realm.php.
const ARMY_SVG='<svg class="army-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 4 5v6c0 6 3 9 8 11 5-2 8-5 8-11V5zM12 6l1.500 3.200 3.500.4-2.600 2.400.7 3.500L12 13.800 8.900 15.500l.7-3.500L7 9.600l3.500-.4z"/></svg>';
const armyXp=n=>`<span class="army-xp" title="Hadsereg-tapasztalat">${ARMY_SVG}<b>${n}</b></span>`;
const armyChip=n=>n?`<span class="need ${S.army.xp>=n||S.mapAdmin?'ok':'missing'}">${ARMY_SVG} ${S.army.xp}/${n} hadsereg-tapasztalat</span>`:'';
function armyInfo(){const X=S.rules.army.xp;openModal(`<h3>Hadsereg-tapasztalat</h3><p class="sub">Minden csata tanít valamit az egész seregnek. Most <b>${S.army.xp}</b> pontod van.</p><h4>Honnan jön?</h4><ul class="rules-list"><li>Győzelem erdei ösvényen: <b>${X.forest}</b>, hegyi ösvényen: <b>${X.mountain}</b>. Vesztett vagy félbehagyott csata: ${X.loss}.</li><li>Visszavert betörés: <b>${X.raid}</b>, sikertelen védelem: ${X.raid_lost}.</li><li>A betörők táborának szétverése: <b>${X.camp}</b>.</li><li>Hadjárat: naponta ${X.day}, legfeljebb ${X.campaign}, ha legalább négyen mennek.</li></ul><h4>Mire kell?</h4><ul class="rules-list"><li><b>Hadi tanítás</b> a Gyakorlótéren: az egész sereg tudása.</li><li><b>Hadvezér ág</b> a parancsnok fáján: az alsó négy sor minden fokozata.</li><li><b>Hadi kutatások</b> a Kutatósátorban, például Noricumi acél vagy Jelzőtüzek.</li><li><b>Szakaszminta</b> átrajzolása a Laktanyában.</li></ul><div class="btnrow"><button class="primary" onclick="closeModal()">Rendben</button></div>`)}
const armyBar=text=>`<div class="army-bar">${armyXp(S.army.xp)}<span><b>Hadsereg-tapasztalat</b><small>${text}</small></span><button class="small" onclick="armyInfo()">Honnan jön?</button></div>`;

/** Hadi tanítás: négy ág, mindegyik csúcsán egy olyan tudás, amelyből csak egy lehet. */
function doctrineTab(){
 const have=S.army.doctrines,all=ALL_NODES('doctrines'),free=S.mapAdmin,state=(k,t)=>{const on=have.includes(k),open=!treeBlocked('doctrines',t,have);return {on,open,can:open&&!on&&(free||S.army.xp>=t.cost),rank:on?1:0,max:1}};
 const detail=(k,t)=>{const on=have.includes(k),why=on?'':treeBlocked('doctrines',t,have),old=t.top&&have.find(x=>x!==k&&all[x].top);return `<div class="title-row"><span class="badge">${glyph(t.icon)}</span><div><h3>${t.name}</h3><small>${on?'✓ a sereg tudja':t.top?'az ág csúcsa':'hadi tanítás'}</small></div></div><p class="lore"><em>${t.text}</em></p><p class="gain ${on?'now':''}"><small>Az egész seregnek</small>${gainText(t.gain).join('<br>')}</p>${t.top?`<p><small>A négy ág csúcsából egyszerre csak egy lehet a tiétek.${old?` Ha ezt megtanuljátok, elvész: <b>${all[old].name}</b>.`:''}</small></p>`:''}${on?'':why?`<p>${padlock} ${why}</p>`:`<div class="needs">${free?'<span class="need ok">Admin módban ingyenes</span>':armyChip(t.cost)}</div><button id="doctrine" class="primary wide" onclick="${old?`ask('Lecserélitek a csúcsot?','Ha megtanuljátok ezt: ${t.name}, akkor elvész: ${all[old].name}. A ráköltött tapasztalat nem jön vissza.','Megtanuljuk',()=>doAct('doctrine_learn',{doctrine:'${k}'}))`:`doAct('doctrine_learn',{doctrine:'${k}'})`}" ${free||S.army.xp>=t.cost?'':'disabled'}>Megtanuljuk</button>${free||S.army.xp>=t.cost?'':`<p>Még ${t.cost-S.army.xp} pont hiányzik.</p>`}`}`};
 return `<div class="title-row"><h3>Hadi tanítás</h3></div><p class="sub">Így harcol a <b>teljes sereged</b>. Kezdd azzal az ággal, amelyik a katonáidhoz illik: ${S.soldiers.filter(s=>s.combat_role==='ranged').length} lövészed, ${S.soldiers.filter(s=>s.combat_role!=='ranged').length} közelharcosod van.</p>${armyBar('Győzelmekből, visszavert betörésekből és hadjáratokból gyűlik.')}${treeView('doctrines',have,state,detail)}`
}

/** A helyőrség céljai: egyszerre egy, napok alatt valósul meg. */
function focusTab(){
 const locked=shut('focus'),F=S.realm.focus,have=F.done,all=ALL_NODES('focuses'),run=F.run&&all[F.run],gone=t=>t.not&&have.includes(t.not),paid=k=>+(F.days[k]||0);
 const state=(k,t)=>{const on=have.includes(k),open=!gone(t)&&!treeBlocked('focuses',t,have);return {on,run:F.run===k,open,can:open&&!on&&!F.run&&!locked,rank:on?1:0,max:1}};
 const now=o=>Object.entries(o||{}).map(([k,n])=>k==='gold'?`+${moneyText(n)}`:k==='fame'?`+${n} hírnév`:k==='csp'?`+${n} CSP`:k==='army_xp'?`+${n} hadsereg-tapasztalat`:k==='relation'?`+${n} viszony minden ismert szomszéddal`:`+${n} ${esc(itemBySlug(k).name.toLowerCase())}`).join('<br>');
 const detail=(k,t)=>{const on=have.includes(k),why=on?'':gone(t)?`Már a másik utat jártátok végig: <b>${all[t.not].name}</b>.`:treeBlocked('focuses',t,have),left=t.days-paid(k);return `<div class="title-row"><span class="badge">${glyph(t.icon)}</span><div><h3>${t.name}</h3><small>${on?'✓ elértétek':F.run===k?`még ${left} nap`:`${left} nap`}</small></div></div><p class="lore"><em>${t.text}</em></p><p class="gain ${on?'now':''}"><small>Állandó előny</small>${gainText(t.gain).join('<br>')}</p>${t.now&&!on?`<p class="gain"><small>Azonnal, amikor elkészül</small>${now(t.now)}</p>`:''}${t.not&&!on?`<p class="either"><b>Vagy ez, vagy a másik:</b> ${all[t.not].name}. ${gone(t)?'':'Amelyiket befejezitek, az kizárja a párját.'}</p>`:''}${on?'':why?`<p>${padlock} ${why}</p>`:F.run===k?`${bar(paid(k)/t.days*100)}<p>${paid(k)}/${t.days} nap telt el. Magától halad, nem kell hozzá semmi.</p>${S.mapAdmin?`<button class="small" onclick="doAct('focus_finish')">Befejezés most (admin)</button>`:''}`:locked?`<p>${padlock} Előbb legyen tisztje mind a négy beosztásnak.</p>`:`<button id="focus" class="primary wide" onclick="doAct('focus_start',{focus:'${k}'})">${run?'Váltás erre a célra':paid(k)?'Folytatjuk':'Ez legyen a cél'} · ${left} nap</button>${run?`<p><small>A mostani cél (${run.name}) félbemarad, de a haladása megmarad.</small></p>`:''}`}`};
 return `<div class="title-row"><h3>A helyőrség céljai</h3><small>${have.length}/${Object.keys(all).length} elérve</small></div><p class="sub">Mivé legyen a tábor? Válassz egy célt: ingyen van, napról napra magától halad, és a végén <b>örökre</b> megmarad az előnye. Egyszerre csak egyen dolgozhattok.</p>${locked?`<div class="message tip"><b>${padlock} Előbb töltsétek be a tisztikart</b><p>Célt akkor választhattok, amikor mind a négy beosztásnak van tisztje. Most ${Object.keys(S.officers).length}/${Object.keys(S.rules.officers).length}:</p><div class="posts">${Object.entries(S.rules.officers).map(([k,o])=>{const s=S.soldiers.find(x=>+x.id===+S.officers[k]);return `<span class="pill ${s?'ok':''}">${s?'✓':'○'} ${o.name}${s?`: ${esc(s.name)}`:''}</span>`}).join('')}</div><div class="btnrow"><button class="primary small" onclick="officersTab='posts';officers()">Tisztek kinevezése</button></div></div>`:''}
 ${locked&&!run?'':`<div class="focus-now ${run?'':'none'}">${run?`<span class="badge">${glyph(run.icon)}</span><div><small>Most ezen dolgoztok</small><b>${run.name}</b>${bar(paid(F.run)/run.days*100)}<small>${paid(F.run)}/${run.days} nap · még ${run.days-paid(F.run)} nap</small></div>`:`<div><b>Nincs kijelölt cél</b><small>Minden nap elvész, amíg nem választotok. Kattints egy világító négyzetre.</small></div>`}</div>`}${treeView('focuses',have,state,detail)}`
}

/** Rendeletek: néhány napos döntések hírnévért, CSP-ért vagy pénzért. */
function decreeTab(){
 const D=S.realm.decrees,run=Object.entries(D).filter(([k,d])=>d.left>0),R=S.rules,have={csp:+S.state.csp,fame:S.career.fame,gold:+S.state.gold,army_xp:S.army.xp},next=R.ranks[S.career.rank+1],free=S.mapAdmin;
 const price=(k,n)=>`<span class="need ${free||have[k]>=n?'ok':'missing'}">${k==='gold'?`${COIN} ${money(n)}`:k==='army_xp'?`${ARMY_SVG} ${n} tapasztalat`:k==='csp'?`${n} CSP`:`✦ ${n} hírnév`}</span>`;
 const now=o=>Object.entries(o||{}).map(([k,n])=>({csp:`+${n} CSP`,fame:`+${n} hírnév`,army_xp:`+${n} hadsereg-tapasztalat`,morale:`${n>0?'+':'−'}${Math.abs(n)} morál mindenkinek`,relation:`+${n} viszony minden ismert szomszéddal`})[k]);
 const card=([k,d])=>{const s=D[k]||{left:0,wait:0},on=s.left>0,poor=!free&&Object.entries(d.pay).some(([w,n])=>have[w]<n),full=d.days&&run.length>=R.decreeSlots&&!on;return `<article class="card decree ${on?'on':s.wait?'rest':''}"><div class="title-row"><span class="badge">${glyph(d.icon)}</span><div><h4>${d.name}</h4><small>${d.days?`${d.days} napig hat`:'azonnal hat'}</small></div></div><p class="sub"><em>${d.text}</em></p><p class="gain">${[...gainText(d.gain),...now(d.now)].join('<br>')}</p>${on?`<p class="good"><b>✓ Érvényben, még ${s.left} nap</b></p>`:s.wait?`<p class="sub">Újra kiadható: ${s.wait} nap múlva.</p>`:`<div class="needs">${Object.entries(d.pay).map(p=>price(...p)).join('')}</div><button class="primary" id="decree-${k}" onclick="doAct('decree',{decree:'${k}'})" ${poor||full?'disabled':''}>${d.days?'Kihirdetem':'Megteszem'}</button>${full?`<small>Egyszerre ${R.decreeSlots} rendelet lehet érvényben.</small>`:''}`}</article>`};
 const list=Object.entries(R.decrees);
 return `<div class="title-row"><h3>Rendeletek</h3><small>${run.length}/${R.decreeSlots} érvényben</small></div><p class="sub">Akkor adj ki egyet, amikor épp jól jön: betörés előtt dupla őrséget, hosszú út előtt erőltetett menetet, sok sebesültnél ügyeletet. Utána pihentetni kell.</p><div class="army-bar"><span><b>${have.csp} CSP</b></span><span><b>✦ ${have.fame} hírnév</b>${next&&!shut('career')?`<small>A következő ranghoz ${next.fame} kell. A rangodat nem veszíted el, de az elköltött hírnevet újra össze kell gyűjteni.</small>`:''}</span><span>${COIN} ${money(have.gold)}</span>${armyXp(have.army_xp)}</div>
 <h3 style="margin-top:14px">Néhány napig hatnak</h3><div class="grid decrees">${list.filter(([,d])=>d.days).map(card).join('')}</div><h3 style="margin-top:16px">Azonnal hatnak</h3><div class="grid decrees">${list.filter(([,d])=>!d.days).map(card).join('')}</div>`
}

/** Szakaszminta: ki legyen a szakaszban, és milyen bónusz jár a jó arányért. */
const ROLES={foot:['közelharcos','⚔'],ranged:['lövész','➶'],horse:['eques','♞']},SHAPE_TEXT={attack:n=>`+${n}% támadás`,melee:n=>`+${n}% támadás a közelharcosoknak`,ranged:n=>`+${n}% támadás a lövészeknek`,mounted:n=>`+${n}% támadás a lovasoknak`,defense:n=>`+${n} védelem`,block:n=>`+${n}% blokkolás`,crit:n=>`+${n}% kritikus találat`,speed:n=>`+${n} gyorsaság`};
const roleOf=s=>s.class==='Eques'?'horse':s.combat_role==='ranged'?'ranged':'foot',countRoles=men=>men.reduce((a,s)=>(a[roleOf(s)]++,a),{foot:0,ranged:0,horse:0});
/** Ugyanígy dönt a szerver (game_shape). */
const shapeOf=m=>{const all=m.foot+m.ranged+m.horse;return all?Object.keys(S.rules.army.shapes).find(k=>Object.keys(ROLES).every(r=>{const p=Math.round(100*m[r]/all),[a,b]=S.rules.army.shapes[k][r];return p>=a&&p<=b}))||'':''};
const shapeMatch=(plan,men)=>{const sum=o=>o.foot+o.ranged+o.horse;return Object.keys(ROLES).reduce((a,r)=>a+Math.min(plan[r],men[r]),0)/Math.max(1,sum(plan),sum(men))};
const shapeGain=(k,x=1)=>Object.entries(S.rules.army.shapes[k].gain).map(([g,n])=>SHAPE_TEXT[g](dec(Math.round(n*x*10)/10))).join(', ');
let designs={};
function designStep(n,role,by){const d=designs[n];d[role]=Math.max(0,Math.min(16,d[role]+by));barracks()}
function designBox(n){
 const R=S.rules.army,men=countRoles(S.soldiers.filter(s=>+s.squad===n)),saved=S.army.designs[n],d=designs[n]??={...(saved||men)},all=d.foot+d.ranged+d.horse,key=shapeOf(d),same=saved&&Object.keys(ROLES).every(r=>saved[r]===d[r]),cost=saved?R.design.xp:0,match=shapeMatch(d,men),boost=1+(S.bonus.shape||0)/100,bad=all<R.design.min||all>R.design.max,left=Object.keys(ROLES).some(r=>d[r]>men[r]);
 return `<div class="pack design"><div class="title-row"><b>Szakaszminta${key?`: ${R.shapes[key].name}`:''}</b><button class="small" onclick="shapeInfo()">Melyik arány mire jó?</button></div><div class="design-row">${Object.entries(ROLES).map(([r,[name,icon]])=>`<div><span>${icon} ${name}</span><div class="stepper"><button class="small" onclick="designStep(${n},'${r}',-1)" aria-label="Kevesebb ${name}" ${d[r]?'':'disabled'}>−</button><b>${d[r]}</b><button class="small" onclick="designStep(${n},'${r}',1)" aria-label="Több ${name}">+</button></div><small class="${men[r]<d[r]?'bad':''}">most ${men[r]} van</small></div>`).join('')}</div>
 ${bad?`<p class="bad">A minta ${R.design.min} és ${R.design.max} fő közötti lehet.</p>`:key?`<p>${match>=R.design.full?`Ösvényen és rajtaütésnél: <b class="good">${shapeGain(key,match*boost)}</b>`:`<b class="bad">Még nem hat.</b> Teljes szakasszal: ${shapeGain(key,boost)}`}<br><small>A szakasz ${Math.round(match*100)}%-ban felel meg a mintának. A bónusz ennyiedrésze jár, ${Math.round(R.design.full*100)}% alatt semennyi.</small></p>`:'<p class="sub">Ez az arány nem illik egyik bevált formához sem, ezért nem jár érte bónusz.</p>'}
 <div class="btnrow">${same?'<span class="pill ok">✓ ez a szakasz mintája</span>':`<button class="small primary" onclick="doAct('design_save',{squad:${n},foot:${d.foot},ranged:${d.ranged},horse:${d.horse}})" ${bad||!S.mapAdmin&&S.army.xp<cost?'disabled':''}>Minta mentése · ${cost&&!S.mapAdmin?`${cost} hadsereg-tapasztalat`:'ingyen'}</button>${saved?`<button class="small" onclick="delete designs[${n}];barracks()">Mégse</button>`:''}`}${same&&left?`<button class="small primary" onclick="doAct('design_fill',{squad:${n}})">Feltöltés a Helyőrségből</button>`:''}</div></div>`
}
function shapeInfo(){const R=S.rules.army,pc=([a,b])=>a<=0?`legfeljebb ${b}%`:b>=100?`legalább ${a}%`:`${a}–${b}%`;openModal(`<h3>Bevált arányok</h3><p class="sub">A minta azt mondja meg, kikből álljon a szakasz. Ha az arány jó, a szakasz az ösvényeken és a rajtaütéseknél bónuszt kap. Az első minta ingyenes, az átrajzolás ${R.design.xp} hadsereg-tapasztalat.</p>${Object.values(R.shapes).map(s=>`<div class="relic"><div><b>${s.name}</b><p class="sub">${s.text}</p><small>⚔ ${pc(s.foot)} · ➶ ${pc(s.ranged)} · ♞ ${pc(s.horse)}</small><br><b class="good">${Object.entries(s.gain).map(([g,n])=>SHAPE_TEXT[g](n)).join(', ')}</b></div></div>`).join('')}<div class="btnrow"><button class="primary" onclick="closeModal()">Rendben</button></div>`)}

/** Ami a csapaton kívül még számít: minta, ellátás, a hely szűkössége. */
function fieldNote(f,men=0){if(!f)return '';const l=[],s=f.shape,u=f.supply;
 if(s.key)l.push(Object.keys(s.gain).length?`<span class="good">▲ ${s.name} (${s.match}%): ${Object.entries(s.gain).map(([g,n])=>SHAPE_TEXT[g](dec(n))).join(', ')}</span>`:`<span>${s.name}: csak ${s.match}%-ban teljes a minta, ezért nem hat</span>`);
 if(u.cut)l.push(`<span class="bad">▼ Távoli ellátás: −${u.cut}% támadás</span>`);
 if(f.width)l.push(`<span>⇄ Szűk járat: elöl ${f.width} közelharcos és mögöttük ${Math.ceil(f.width/2)} lövész harcol, a többi tartalék</span>`);
 return l.length?`<div class="field-note">${l.join('')}</div>`:''}
const supplyText=x=>x.supply?`<span class="bad">Ellátás: −${x.supply}% támadás</span>`:'<span class="good">Ellátás: rendben</span>';
function supplyInfo(){const L=S.rules.army.supply;openModal(`<h3>Távolsági ellátás</h3><p class="sub">Aki messze van a raktártól, éhesebb és fáradtabb. Az ellátott körzeten túl hexánként ${Math.round(L.step*100)}%-kal gyengül a támadás, legfeljebb ${Math.round(L.worst*100)}%-kal.</p><ul class="rules-list"><li><b>Helyőrség:</b> ${L.home} hexán belül mindenkit ellát.</li><li><b>Előretolt raktár:</b> a térképen építhetitek egy felfedezett területre (${L.max} lehet). ${L.depot} hexán belül lát el.</li><li><b>Baráti helyőrség:</b> legalább +${L.score} kapcsolatnál ${L.friend} hexán belül segít.</li><li><b>Málhás ló:</b> ha legalább egy veletek tart az ösvényre, ${L.horse} hexával messzebb ér az ellátás.</li><li><b>Hadi tanítás, célok, Erőltetett menet:</b> ezek is növelik a távolságot. Most: <b>+${S.bonus.reach||0} hexa</b>.</li></ul><p class="sub">Az ösvényekre és a tábor elleni rajtaütésre számít. A hadjáratok a saját málhájukból élnek.</p><div class="btnrow"><button class="primary" onclick="closeModal()">Rendben</button></div>`)}
const isDepot=c=>S.army.depots.some(d=>d.q===+c.q&&d.r===+c.r);

/** Beásás és kémek a Védelem oldalon. */
function digCard(){const D=S.army.dig,R=S.rules.army.dig,p=Math.round(D.average*R.attack*1000)/10,v=Math.round(D.average*R.defense*10)/10;return `<div class="card"><h3>Beásás</h3><p class="sub">Aki itthon marad, minden nappal jobban ismeri a helyét a palánknál, legfeljebb ${D.max} napig. Aki kimegy a kapun, elölről kezdi.</p>${bar(D.average/D.max*100)}<p>Átlagosan <b>${dec(D.average)}/${D.max} nap</b> · teljesen beásta magát: <b>${D.full}/${D.home}</b></p><p>Betörésnél most: <b class="good">+${dec(p)}% támadás, +${dec(v)} védelem</b> az itthoniaknak.</p></div>`}
function askPlot(t){const P=S.rules.spy;ask('Szabotázs?',`A kém szétzülleszti a csapatot: ${Math.round(P.cut*100)}%-kal kevesebben jönnek. ${P.caught}% eséllyel közben lebukik, és új embert kell küldeni.`,`Szabotázs · ${P.plot_csp} CSP`,()=>doAct('spy_plot',{tribe:t}))}
function spyPanel(){const P=S.rules.spy,V=S.realm.spies;if(shut('spies')&&S.raid.last)return `<div style="margin-top:16px">${lockCard('spies')}</div>`;if(!V.open)return '';const used=V.tribes.filter(t=>t.known!=null).length,free=S.mapAdmin,poor=!free&&(+S.state.gold<P.gold||+S.state.csp<P.csp);
 const row=t=>{const on=t.known!=null,coming=S.raid.coming;return `<article class="card spy ${on?'on':''} ${t.comes?'danger':''}"><h4>${esc(t.name)}</h4>${on?`${bar(t.known)}<small>${t.known}% ismeret · naponta +${P.daily+(S.bonus.spy||0)}%</small><p>${t.comes===null?'Az embered most próbál közel kerülni hozzájuk.':!t.comes?'<b class="good">Nem készülnek ellenetek.</b> Hívd vissza, és küldd egy másik törzshöz.':`<b class="bad">Ők készülnek!</b> ${t.in==null?'Hogy mikor, az még kiderül.':coming?'A csapat úton van, a következőt utána tervezik.':t.in?`Nagyjából <b>${t.in} nap</b> múlva indulnak el.`:'<b>Ma vagy holnap</b> indulnak.'}${t.men?` Várhatóan <b>${t.men} harcos</b>.`:t.in==null?'':' A létszámuk még nem ismert.'}${t.plot?' <b class="good">Megbontottátok őket.</b>':''}`}</p>${t.known>=P.count?`<small class="good">Ha ők támadnak: +${P.edge}% támadás a védőknek</small>`:''}<div class="btnrow">${t.comes&&!t.plot&&!coming?`<button class="small primary" data-t="${esc(t.name)}" onclick="askPlot(this.dataset.t)" ${t.known<P.plot||!free&&+S.state.csp<P.plot_csp?'disabled':''}>Szabotázs${t.known<P.plot?` · ${P.plot}%-tól`:''}</button>`:''}<button class="small" onclick="doAct('spy_recall',{tribe:this.dataset.t})" data-t="${esc(t.name)}">Visszahívás</button></div>`:`<p class="sub">${esc(t.note)}</p>${t.comes===false?'<p class="good"><b>✓ Kizárva:</b> nem ők készülnek.</p>':''}<button class="small" onclick="doAct('spy_send',{tribe:this.dataset.t})" data-t="${esc(t.name)}" ${used>=V.slots||poor||t.comes===false?'disabled':''}>Kém küldése</button>`}</article>`};
 return `<h3 style="margin-top:20px">Hírszerzés <small>${used}/${V.slots} kém</small></h3><p class="sub">A kereskedők szerint ezek közül a törzsek közül az egyik betörésre készül. Egy kém előre megtudja, ők-e azok (${P.who}%), mikor (${P.when}%) és hányan (${P.count}%) jönnek. Ára ${P.csp} CSP és ${moneyText(P.gold)}, a napi bére ${moneyText(P.keep)}. Naponta ${P.risk}% eséllyel lebukik.</p><div class="grid spies">${V.tribes.map(row).join('')}</div>`}

// [KUTATÓSÁTOR] Technológiák, saját tervlapok és a tudós.
let researchTab='tree';
/** Melyik technológia hiányzik egy épületszinthez? Ugyanígy dönt a szerver (game_research_gate). */
function researchGate(k,level,job){if(S.mapAdmin||paidFor(job)>0)return '';return Object.entries(S.rules.gates[k]||{}).find(([from,key])=>level>=+from&&!S.research.done.includes(key))?.[1]||''}
const gateNote=key=>`<p class="forge-lock">${padlock} Előbb ki kell kutatni: <b>${ALL_NODES('research')[key].name}</b>.</p><button class="small" onclick="researchGo('${key}')">Irány a Kutatósátor</button>`;
function researchGo(key){researchTab='tree';treeTab.research=Object.entries(S.rules.research).find(([,b])=>b.list[key])[0];treePick.research=key;page==='research'?render():go('research')}
const needChips=(items,gold)=>Object.entries(items).map(([k,n])=>{const i=itemBySlug(k);return `<span class="need ${+i.qty>=n?'ok':'missing'}"><img src="${asset(i.image)}" alt="">${esc(i.name)} ${i.qty}/${n}</span>`}).join('')+(gold?`<span class="need ${+S.state.gold>=gold?'ok':'missing'}">${COIN} ${money(gold)}</span>`:'');
function research(){
 const lv=levelOf('research'),X=S.research,intro='Itt születnek az új technológiák: magasabb épületszintek, fegyverkiegészítők és saját tervrajzok. Pénzbe kerülnek, a haladók ametisztbe és rubinba is.';
 if(!lv)return view('Kutatósátor',`<div class="panel">${heroArt('camp_research.webp','A Kutatósátor még nem épült fel',intro)}${upgradeButton('research','Kutatósátor építése')}<h3 style="margin-top:20px">A sátor szintjei</h3>${perkList('research')}${back()}</div>`);
 const all=ALL_NODES('research'),full=X.run.length>=X.slots,s=S.soldiers.find(x=>+x.id===X.scholar),R=S.rules.researchRules;
 const running=X.run.map(r=>{const p=r.plan&&S.rules.smith.plans[r.plan],total=stamp(r.until)-stamp(r.started);return `<div><div class="run-head">${p?`<img src="${asset(gearImage(p.base,p.color))}" alt="">`:glyph(all[r.key].icon)}<div><small>${p?'Tervlap készül':'Kutatás folyik'}</small><br><b>${esc(p?p.name:all[r.key].name)}</b></div></div>${bar((1-(stamp(r.until)-simNow())/Math.max(1,total))*100)}<small>Elkészül: <b>${timer(r.until)}</b> múlva. Levél jön róla.</small></div>`}).join('')+Array.from({length:Math.max(0,X.slots-X.run.length)},()=>'<div class="idle"><b>Szabad asztal</b><small>Válassz egy technológiát a fán, vagy egy lapot a Rajzasztalon.</small></div>').join('');
 const scholar=s?`<div class="with-face"><div><small>A tudós</small><br><b>${esc(s.name)}</b><p class="sub">${s.intelligence} intelligencia: minden munka ${Math.min(R.scholar_max,R.scholar*s.intelligence)}%-kal rövidebb.</p><button class="small" onclick="doAct('scholar_dismiss')">Felmentés</button></div><span class="face">${bust(s)}</span></div>`:`<b>Nincs tudós a sátorban</b><small>Egy tudósnak kiképzett katona itt szolgálhat. Minden pont intelligenciája ${R.scholar}%-kal rövidíti a munkát. Közben nem harcol.</small>${S.trainings.some(t=>t.kind==='scholar')?`<small>Tanul: <b>${esc(S.soldiers.find(x=>+x.id===+S.trainings.find(t=>t.kind==='scholar').soldier_id).name)}</b>, elkészül ${timer(S.trainings.find(t=>t.kind==='scholar').finish_at)} múlva.</small>`:''}<button class="small" onclick="${S.scholars.length?'pickScholar()':"schoolGo('scholar')"}">${S.scholars.length?'Tudós kijelölése':'Tudós kiképzése'}</button>`;
 const have=X.done,state=(k,t)=>{const on=have.includes(k),run=X.run.some(r=>r.key===k),open=!treeBlocked('research',t,have)&&lv>=t.level;return {on,run,open,can:open&&!on&&!run&&!full,rank:on?1:0,max:1}};
 const detail=(k,t)=>{const job='study:'+k,gold=Math.ceil(t.gold*(1-(S.bonus.studygold||0)/100)),started=paidFor(job)>0,free=freeJob(job),why=treeBlocked('research',t,have),r=X.run.find(x=>x.key===k),fit=t.fit&&S.rules.fits[t.fit],war=+(S.rules.army.tech[k]||0),raw=!free&&!started&&war>S.army.xp,poor=raw||!free&&!started&&(+S.state.gold<gold||Object.entries(t.items).some(([i,n])=>+itemBySlug(i).qty<n));
  return `<div class="title-row"><span class="badge">${glyph(t.icon)}</span><div><h3>${t.name}</h3><small>${have.includes(k)?'✓ kikutatva':r?'most dolgoznak rajta':`${hoursText(Math.max(1,t.hours*X.factor))} munka`}</small></div></div><p class="lore"><em>${t.text}</em></p><p class="gain ${have.includes(k)?'now':''}"><small>Ezt adja</small>${[...gainText(t.gain),...(fit?[`Új kiegészítő: <b>${fit.name}</b> (${bonusText(fit.stats)}) erre: ${SMITH_GROUPS[fit.group][0].toLowerCase()}`]:[]),...(t.opens?[t.opens]:[])].join('<br>')}</p>${have.includes(k)?'':r?`<p>Elkészül: <b>${timer(r.until)}</b> múlva.</p>`:`${lv<t.level?`<p>${padlock} <b>${t.level}. szintű Kutatósátor</b> kell hozzá, a tiéd ${lv}. szintű.</p>`:''}${why?`<p>${padlock} ${why}</p>`:''}<div class="needs">${free?'<span class="need ok">Admin módban ingyenes</span>':started?'<span class="need ok">✓ már kifizetve</span>':needChips(t.items,gold)+armyChip(war)}</div>${why||lv<t.level?'':full&&!free?`<p>Mind a ${X.slots} asztal foglalt. Ha egy munka elkészül, ezt is elkezdhetitek.</p>`:stepButton(job,t.csp,'Kutatás',`doAct('study',{key:'${k}'})`,poor||full)+(raw?'<p class="bad">Kevés a hadsereg-tapasztalat: győzelmekből és visszavert betörésekből gyűlik.</p>':poor?'<p class="bad">Nincs elég '+(+S.state.gold<gold?'pénzed':(+itemBySlug('gem').qty<(t.items.gem||0)?'ametisztetek':'rubinotok')+'. Bányásszatok egy felfedezett hegyen, vagy járjátok végig egy hegy veszélyes ösvényét')+'.</p>':`<p><small>A CSP egyesével is befizethető. Utána a sátor magától dolgozik.</small></p>`)}`}`};
 const desk=()=>{if(!have.includes('desk'))return `<div class="message tip"><b>Rajzasztal</b><p>Itt magatok dolgozhatjátok ki a hiányzó tervlapokat. Ehhez előbb ki kell kutatni: <b>${all.desk.name}</b>.</p><button class="small" onclick="researchGo('desk')">Megmutatom a fán</button></div>`;if(shut('smithy'))return lockCard('smithy');
  const list=Object.entries(X.drafts);return `<div class="message tip"><b>Rajzasztal</b><p>Egy munka egy lapot ad. Csak olyan tárgy rajzán dolgozhattok, amelyből van nálatok. ${have.includes('reverse')?'A Visszafejtéssel teljesen új színt is elkezdhettek.':`Teljesen új rajzhoz ezt kell kikutatni: <button class="linkish" onclick="researchGo('reverse')">${all.reverse.name}</button>.`}</p></div>${list.length?`<div class="grid">${list.map(([k,d])=>{const p=S.rules.smith.plans[k],n=planPages(k),job='study:page:'+k,run=X.run.find(r=>r.plan===k);return `<article class="card plan"><div class="forge-have">${gearPic({image:gearImage(p.base,p.color)})}<div><h4>${esc(p.name)}</h4><small>${n?`${n}/${p.pages} lap van meg`:'új rajz'} · ${hoursText(d.hours)} munka</small></div></div><div class="plan-pages">${Array.from({length:p.pages},(_,x)=>`<i class="${x<n?'on':''}"></i>`).join('')}</div>${run?`<p>Készül: <b>${timer(run.until)}</b> múlva.</p>`:`<div class="needs">${freeJob(job)?'<span class="need ok">Admin módban ingyenes</span>':paidFor(job)?'<span class="need ok">✓ a papirusz kifizetve</span>':needChips({},d.gold)}</div>${stepButton(job,d.csp,'Egy lap kidolgozása',`doAct('draft',{plan:'${k}'})`,full||!paidFor(job)&&!freeJob(job)&&+S.state.gold<d.gold,true)}${full?'<small>Most minden asztal foglalt.</small>':''}`}</article>`}).join('')}</div>`:`<p class="notice">Most nincs megkezdett tervrajzotok. Az első lapot az ösvényeken, városokban és küldetésekért találhatjátok.</p>`}`};
 view('Kutatósátor',`<div class="panel">${heroArt('camp_research.webp',`Kutatósátor · ${lv}. szint`,intro,`<div class="count-badge">${have.length}/${Object.keys(all).length}<small>kikutatva</small></div>`,`<div class="hero-extra"><div style="width:auto;flex:1 1 280px"><b>Készleted</b><div class="needs"><span class="need">${COIN} <b>${money(S.state.gold)}</b></span>${['gem','ruby'].map(g=>`<span class="need"><img src="${asset(itemBySlug(g).image)}" alt="">${itemBySlug(g).name} <b>${itemBySlug(g).qty}</b></span>`).join('')}<span class="need">${S.state.csp} CSP</span></div><p class="sub">Az ametiszt a 3. szintű kutatásoktól kell, a rubin a 4. szintűektől. Mindkettő bányászva kerül elő a hegyekben, néha egy-egy szem, vagy egy barlang mélyén. <button class="linkish" onclick="go('map2')">Térkép</button></p></div><div><b>A sátor fejlesztése</b>${upgradeButton('research','',true)}</div></div><details class="smith-levels"><summary>Mit ad a sátor minden szintje?</summary>${perkList('research')}</details>`)}
 <div class="study-run">${running}<div>${scholar}</div></div><div class="tabs">${[['tree','Technológiák'],['draft','Rajzasztal']].map(([k,n])=>`<button class="${researchTab===k?'selected':''}" onclick="researchTab='${k}';render()">${n}</button>`).join('')}</div>${researchTab==='draft'?desk():treeView('research',have,state,detail)}${treeSum()}${back()}</div>`)
}
function pickScholar(){
 const men=homeSoldiers().filter(s=>S.scholars.includes(+s.id)&&!S.squads.some(q=>+q.leader_id===+s.id)).sort((a,b)=>b.intelligence-a.intelligence),R=S.rules.researchRules;
 openModal(`<h3>Ki legyen a tudós?</h3><p class="sub">A legokosabb katona ér itt a legtöbbet. Amíg a sátorban szolgál, nem megy útra, és betöréskor sem harcol.</p>${men.slice(0,30).map(s=>`<button class="choice" onclick="closeModal();doAct('scholar_appoint',{soldier_id:${s.id}})">${bust(s)}<span>${esc(s.name)}<small>${esc(s.unit)} · ${esc(squadName(s.squad))} · ${s.intelligence} intelligencia</small></span><b>−${Math.min(R.scholar_max,R.scholar*s.intelligence)}%</b></button>`).join('')||'<p class="notice">Most nincs itthon szabad tudósod.</p>'}<div class="btnrow"><button class="primary" onclick="schoolGo('scholar')">Tudós kiképzése</button><button onclick="closeModal()">Mégse</button></div>`)
}

// [LEVELEK] A legfontosabb hírek. Egy új levél egyszer magától megnyílik középen, utána itt olvasható.
const MAIL_ICON={raid:'swords',alarm:'tower',research:'book',rome:'column',campaign:'banner',urgent:'bolt',warn:'coins',story:'laurel'},MAIL_PAGE={defence:'Védelem',research:'Kutatósátor',smithy:'Kovácsműhely',buildings:'Építőudvar',career:'Válasz a levélre',command:'Fejlődési fa',campaign:'Hadjáratok',quests:'Küldetések',store:'Raktár',training:'Gyakorlótér',relics:'Relikviák',goals:'A helyőrség céljai'};
const gameDay=l=>`${l.day}. nap`;
function letters(){
 const fresh=S.letters.filter(l=>!+l.seen).length;
 view('Levelek',`<div class="panel"><div class="title-row"><div><h2>Levelek</h2><p class="sub">Csak a legfontosabb hírek: betörések, kutatások, hazatérő hadjáratok, római levelek. A mindennapi események a helyőrség naplójában vannak.</p></div>${fresh?`<button class="small" onclick="doAct('letters_read')">Mind olvasott</button>`:''}</div><div class="mail-list">${S.letters.map(l=>`<button class="mail-row ${+l.seen?'':'new'}" onclick="openLetter(${l.id})"><span class="seal">${glyph(MAIL_ICON[l.kind]||'letter')}</span><span style="min-width:0"><b>${esc(l.title)}</b><p>${esc(l.body)}</p></span><small>${gameDay(l)}</small></button>`).join('')||'<p class="notice">Még nem jött levél. Ha valami fontos történik, itt megtalálod.</p>'}</div>${back()}</div>`)
}
const mailWaiting=()=>S.letters.filter(l=>!+l.popped&&!+l.seen).sort((a,b)=>(b.kind==='raid')-(a.kind==='raid')||a.id-b.id);
let letterBusy=false;
async function openLetter(id){
 const l=S.letters.find(x=>+x.id===+id);if(!l||letterBusy)return;letterBusy=true;let full=l;l.popped=l.seen=1;try{full=(await api('letter_open',{id})).letter}catch(e){toast(e.message,true)}finally{letterBusy=false}
 if(l.kind==='raid'&&raidNew()){S.state.raid_seen=+S.raid.last.id;api('raid_seen',{id:+S.raid.last.id}).catch(()=>{})}
 const n=S.letters.filter(x=>!+x.seen).length;$('#mailCount').hidden=!n;$('#mailCount').textContent=n;$('#mailBtn').classList.toggle('fresh',n>0);
 if(full.data)raidSheet(full.data,full);
 else openModal(`<div class="mail-sheet"><div class="eyebrow">LEVÉL · ${gameDay(l).toUpperCase()}</div><h2>${esc(l.title)}</h2><div class="paper"><span class="seal">${glyph(MAIL_ICON[l.kind]||'letter')}</span>${esc(l.body)}</div>${letterButtons(l)}</div>`);
 if(page==='letters')render()
}
/** Bezárás után a következő új levél magától megnyílik (showUnlocks), ezért a gomb is ezt mondja. */
function letterButtons(l){const n=mailWaiting().length;return `<div class="btnrow"><button class="${n?'primary':''}" style="order:1" onclick="closeModal()">${n?`Következő levél (${n})`:'Bezárás'}</button>${MAIL_PAGE[l.page]?`<button class="${n?'':'primary'}" onclick="letterGo('${l.page}',${l.id})">${MAIL_PAGE[l.page]}</button>`:''}${n?`<button style="order:2" onclick="lettersLater()">A többit később</button>`:''}</div><p class="sub">Később is megtalálod a bal felső borítéknál.</p>`}
function lettersLater(){S.letters.forEach(l=>l.popped=1);api('letters_later').catch(()=>{});closeModal()}
function letterGo(to,id){S.letters.forEach(l=>l.popped=1);api('letters_later').catch(()=>{});closeModal();const l=S.letters.find(x=>+x.id===id);if(to==='career'||to==='relics'){commanderTab=to==='career'?'story':to;to='command'}else if(to==='command')commanderTab='talents';else if(to==='goals'){officersTab=to;to='officers'}if(to==='smithy')smithTab=l.title.startsWith('Kikutattátok')?'upgrade':'plans';if(to==='research')researchTab=l.title.startsWith('Kikutattátok: Rajz')?'draft':'tree';page===to?render():go(to)}
/** [TISZTIKAR] Saját oldal a főmenüben: négy beosztás a táborban. Csak az a kiképzett alakulatvezető nevezhető ki, aki a beosztást kitanulta. A tiszt nem megy útra, és a betörésnél sem harcol. */
const hasSkill=(s,k)=>(S.officerSkills[s.id]||[]).includes(k);
let officersTab='posts';
function officers(){
 const R=S.rules,lv=+S.commander.level;
 /** Mi a következő lépés egy üres beosztásnál? */
 const next=(k,o)=>{const able=S.soldiers.filter(s=>hasSkill(s,k)),ready=able.filter(s=>!s.busy),learn=S.trainings.find(t=>t.kind===k);
  if(ready.length)return `<p class="sub">Kitanulta, és szabad: <b>${esc(ready.map(s=>s.name).join(', '))}</b></p><button class="primary small" onclick="pickOfficer('${k}')">Kinevezés</button>`;
  if(learn)return `<p class="sub">Most tanulja: <b>${esc(S.soldiers.find(s=>+s.id===+learn.soldier_id).name)}</b>, végez ${timer(learn.finish_at)} múlva.</p>`;
  return `<p class="sub">${able.length?`Kitanulta: ${esc(able.map(s=>s.name).join(', '))}, de most foglalt.`:S.soldiers.some(s=>+s.leader)?'Még senki sem tanulta ki ezt a beosztást.':'Előbb képezz ki egy alakulatvezetőt.'}</p><button class="small" onclick="schoolGo('${S.soldiers.some(s=>+s.leader)?'officer':'leader'}')">${S.soldiers.some(s=>+s.leader)?'Alakulatvezető betanítása':'Vezető kiképzése'}</button>`};
 view('Tisztikar',`<div class="panel"><div class="tabs">${[['posts',`Tisztek (${Object.keys(S.officers).length}/${Object.keys(R.officers).length})`],['goals',(shut('focus')?padlock+' ':'')+'Célok'+(shut('focus')||S.realm.focus.run?'':' (!)')]].map(([id,l])=>`<button class="${officersTab===id?'selected':''}" aria-pressed="${officersTab===id}" onclick="officersTab='${id}';officers()">${l}</button>`).join('')}</div>${officersTab==='goals'?focusTab()+back()+'</div>':`<p class="sub">Egy jó tiszt az egész helyőrséget segíti, de a táborban marad: nem indul útra, és betöréskor sem áll a palánkra.</p><div class="message tip"><b>Így lesz valakiből tiszt</b><p>1. Kiképzed <b>alakulatvezetőnek</b>. 2. A Gyakorlótér Kiképzés fülén <b>betanítod</b> a beosztásra. 3. Itt <b>kinevezed</b>. Az alakulata vezetését ekkor leteszi, ezért képezz a helyére új vezetőt. Felmentés után újra alakulatot vezethet.</p></div><div class="grid">${Object.entries(R.officers).map(([k,o])=>{const s=S.soldiers.find(x=>+x.id===+S.officers[k]),lock=lv<o.level&&!s;return `<article class="card officer ${s?'chosen':''}"><div class="title-row"><div><div class="eyebrow">${esc(o.title.toUpperCase())}</div><h3>${lock?padlock+' ':''}${o.name}</h3></div>${s?`<span class="face">${bust(s)}</span>`:''}</div><p class="sub">${o.text}</p><p class="good">${o.gain}</p>${s?`<p><b>${esc(s.name)}</b> <small>${s.level}. szint · ${esc(squadName(s.squad))}</small></p>${dutyBox(k)}<button class="small" ${S.duties[k]?.until?'disabled title="Most a saját feladatán van"':''} onclick="ask('Felmented ${esc(s.name)} tisztet?','Újra harcolhat, és egy vezető nélküli alakulat élére áll, ha van ilyen. Amit megtanult, nem felejti el. Az előny megszűnik.','Felmentem',()=>doAct('officer_dismiss',{officer:'${k}'}))">Felmentés</button>`:lock?`<p class="forge-lock">${padlock} ${o.level}. szintű parancsnok kell hozzá, most ${lv}. szintű vagy.</p>`:next(k,o)}</article>`}).join('')}</div>${back()}</div>`}`)
}
/** Egy kinevezett tiszt saját feladata: két út közül választhatsz, vagy látod, mikor ér haza. */
function dutyBox(k){
 const d=S.duties[k],D=S.rules.duties[k],W=S.rules.dutyWays;if(!d)return '';const left=d.until===null?0:Math.max(0,d.until-S.state.day_counter);
 if(d.until!==null)return `<div class="duty"><b>${D.title}</b><p class="sub">Úton van. ${left?`${left} nap múlva`:'Ma'} ér haza, addig a beosztása előnye szünetel.</p></div>`;
 return `<div class="duty"><b>Saját feladat: ${D.title}</b><p class="sub">${D.text}</p>${d.wait?`<p class="sub">Most pihen, ${d.wait} nap múlva indulhat újra.</p>`:k==='medicus'&&!S.wounded.length?'<p class="sub">Most nincs sebesült, akinek a füvek kellenének.</p>':`${Object.entries(d.ways).map(([w,x])=>`<button class="choice" ${+S.state.csp<S.rules.duty.csp?'disabled':''} onclick="doAct('duty_start',{officer:'${k}',way:'${w}'})"><span><b>${W[w].name}</b><small>${W[w].days} nap · ${x.gain}</small></span><b class="${x.chance<50?'bad':'good'}">${x.chance}%</b></button>`).join('')}<p class="sub">${S.rules.duty.csp} CSP. Az esély a tiszt intelligenciájával nő. Amíg oda van, az előnye szünetel.</p>`}</div>`
}
function pickOfficer(k){
 const o=S.rules.officers[k],men=homeSoldiers().filter(s=>+s.leader&&hasSkill(s,k)).sort((a,b)=>a.power-b.power);
 openModal(`<h3>Ki legyen a ${o.name.toLowerCase()}?</h3><p class="sub">${o.gain} Amíg tiszt, nem harcol, és nem vezet alakulatot.</p>${men.map(s=>`<button class="choice" onclick="closeModal();doAct('officer_appoint',{officer:'${k}',soldier_id:${s.id}})">${bust(s)}<span>${esc(s.name)}<small>${esc(s.unit)} · ${S.squads.some(q=>+q.leader_id===+s.id)?'ezt vezeti: ':''}${esc(squadName(s.squad))} · ${s.level}. szint</small></span><b>${s.power}</b></button>`).join('')||`<p class="notice">Most nincs itthon szabad alakulatvezető, aki ezt a beosztást kitanulta.</p>`}<div class="btnrow"><button onclick="closeModal()">Mégse</button></div>`)
}
const ROMAN=['','I','II','III'];
/** Harcmodorok a Gyakorlótéren: minden alakulatvezető maga tanulja őket, napokig tartó gyakorlással. */
let styleLeader=0;
function stylesTab(){
 const R=S.rules,men=S.soldiers.filter(s=>+s.leader).sort((a,b)=>(+a.squad===0)-(+b.squad===0)||a.squad-b.squad),know=s=>S.styles[s.id]||{};
 const intro='<p class="sub">Az Arcvonalat mindenki ismeri. A többi harcmodort az alakulatvezetőknek kell begyakorolniuk. Az ösvényeken a szakasz azt választhatja, amit a saját vezetője tud. A magasabb fokozathoz győzelmek is kellenek azzal a harcmodorral, ezért érdemes jól megválasztani, mit gyakoroltok.</p>';
 if(!men.length)return intro+`<p class="notice">Még nincs kiképzett alakulatvezetőd. <button class="linkish" onclick="schoolGo('leader')">Vezető kiképzése</button></p>`;
 const l=men.find(s=>+s.id===styleLeader)||men.find(s=>!s.busy)||men[0],lesson=lessonOf(l.id),ground=levelOf('training');
 const pick=s=>{const mine=Object.entries(know(s)).map(([k,n])=>`${R.styles[k].title} ${ROMAN[n]}`).join(', '),on=s===l;return `<button class="pick leader-pick ${on?'picked':''}" aria-pressed="${on}" onclick="styleLeader=${s.id};training()"><span class="face">${bust(s)}</span><span><b>${esc(s.name)}</b><small>${esc(squadName(s.squad))} · ${s.lead} vezetői erő</small><small>${s.busy?dutyText(s):mine||'Még csak az Arcvonalat ismeri'}</small></span></button>`};
 const card=([k,steps])=>{const x=R.styles[k],at=know(l)[k]||0,next=steps[at+1],now=lesson?.style===k,low=next&&+l.lead<next.lead,small=next&&ground<next.ground,won=S.styleWins[l.id]?.[k]||0,few=next&&won<next.wins&&!S.mapAdmin;
  return `<article class="card style-card ${at?'':'shut'}"><h3>${at||now?'':padlock} ${x.title} <small>${x.name}</small></h3><p class="sub">${x.text}</p><p class="sub"><b>Mikor jó?</b> ${x.best}</p><p class="sub"><b>★ ${S.rules.fight.specials[k].name}:</b> ${S.rules.fight.specials[k].text}</p><ol class="tiers">${Object.entries(x.tiers).map(([n,t])=>`<li class="${at>=n?'on':''}"><i>${at>=n?'✓':ROMAN[n]}</i><span><b>${ROMAN[n]}. fokozat</b> <em>${steps[n].lead} vezetői erő · ${steps[n].days} nap · ${steps[n].ground}. szintű Gyakorlótér${steps[n].wins?` · ${steps[n].wins} győzelem`:''}</em><small>${t.gain}</small></span></li>`).join('')}</ol>${now?`<p class="good">Most gyakorolja a ${ROMAN[lesson.tier]}. fokozatot. Még ${timer(lesson.finish_at)}.</p>`:!next?'<p class="good">A legmagasabb fokozaton ismeri.</p>':small?`<p class="forge-lock">${padlock} ${next.ground}. szintű Gyakorlótér kell hozzá, most ${ground}. szintű.</p>`:low?`<p class="forge-lock">${padlock} ${next.lead} vezetői erő kell hozzá, most ${l.lead} van.</p>`:few?`<p class="forge-lock">${padlock} Előbb nyerjen vele ${next.wins} csatát az ösvényeken. Eddig: ${won}.</p>`:`<button class="primary" onclick="doAct('start_style',{soldier_id:${l.id},style:'${k}'})" ${l.busy?'disabled':''}>${ROMAN[at+1]}. fokozat gyakorlása${S.mapAdmin?' · azonnal':` · ${next.days} nap`}</button>`}</article>`};
 return intro+`<div class="pick-grid">${men.map(pick).join('')}</div><h3 style="margin-top:16px">${esc(l.name)} harcmodorai</h3><p class="sub">${l.busy?`Most nem kezdhet újat: ${dutyText(l)}.`:'Egyszerre egy harcmodort gyakorolhat. CSP-be nem kerül, de addig nem harcol, és a szakasza vezető nélkül marad.'} Vezetői erő: a szintje, és minden 3 pont intelligenciája után még 1.</p><div class="grid">${Object.entries(R.styleSteps).map(card).join('')}</div>`
}
/** Mit ér most az attribútum? A more pont hozzáadása után is ugyanígy számol, ahogy a szerver (game_commander_totals). */
function commanderEffect(k,more=0){
 const t=S.commanderTotals,v=t[k]+more,part=(rate,max,n)=>Math.min(max,Math.max(0,n)*rate),num=x=>String(Math.round(x*10)/10).replace('.',','),now=(bonus,rate,max)=>num((bonus-part(rate,max,t[k])+part(rate,max,v))*100);
 return {strength:()=>`Ha ő vezeti a hadjáratot: <b>+${now(t.loot_bonus,.005,.25)}%</b> pénz`,constitution:()=>`Ha ő vezeti a hadjáratot: <b>+${now(t.xp_bonus,.01,1)}%</b> XP a katonáknak`,dexterity:()=>`Minden csatában: <b>+${now(t.battle_bonus,.005,.25)}%</b> támadás a katonáknak`,intelligence:()=>`Követjáráskor átlagosan <b>+${num(4+part(.1,10,v))}</b> kapcsolatpont`}[k]()
}
const commanderNext=k=>({strength:'pontonként +0,5%, legfeljebb 50 pontig',constitution:'pontonként +1%',dexterity:'pontonként +0,5%, legfeljebb 50 pontig',intelligence:'pontonként +0,1'}[k]);
/** Relikviák: három hely a házi oltáron, a többi a ládában pihen. A hiányzókról csak annyi látszik, hol kereshetők. */
const RELIC_GAIN={strength:'a parancsnok ereje',dexterity:'a parancsnok ügyessége',intelligence:'a parancsnok intelligenciája',battle:'% támadás minden csatában',loot:'% pénz a hadjáraton, amelyet te vezetsz',raid:'% támadás a betörések ellen',find:'% esély leletre az ösvényeken',payday:'morál teljes zsoldnapon'};
const relicGain=r=>Object.entries(r.effect).map(([k,n])=>`+${n}${RELIC_GAIN[k][0]==='%'?'':' '}${RELIC_GAIN[k]}`).join(', ');
const relicFrom=f=>({forest:'Veszélyes erdei ösvény végén',mountain:'Veszélyes hegyi ösvény végén',raid:'Egy visszavert barbár betörés után'}[f]||`Hadjáraton, ebből a provinciából: ${f}`);
function relicTab(){
 const list=S.relicList,own=list.filter(r=>r.found),on=own.filter(r=>r.slot).sort((a,b)=>a.slot-b.slot),n=S.rules.relicSlots;
 return `<div class="title-row"><h3>Relikviák</h3><small>${own.length}/${list.length} megvan</small></div><p class="sub">Ritka emlékek a győzelmeitekről és a távoli provinciákból. Mindegyikből egy van. A házi oltáron, a larariumban ${n} fér el, és csak ezek hatnak.</p>
 <div class="altar">${Array.from({length:n},(_,i)=>on[i]?`<button onclick="doAct('relic_place',{relic:'${on[i].key}'})" title="Levétel az oltárról"><i aria-hidden="true">✧</i><b>${esc(on[i].name)}</b><span>${relicGain(on[i])}</span></button>`:'<div>üres hely</div>').join('')}</div>
 ${own.map(r=>`<div class="relic"><i>✧</i><div><b>${esc(r.name)}</b><p class="sub">${esc(r.text)}</p><small><b class="good">${relicGain(r)}</b> · ${esc(r.origin)}, ${esc(r.date)}</small></div><button class="small" onclick="doAct('relic_place',{relic:'${r.key}'})" ${!r.slot&&on.length>=n?'disabled':''}>${r.slot?'Levétel':'Oltárra'}</button></div>`).join('')}
 ${own.length<list.length?`<h4 style="margin-top:14px">Még felfedezésre vár</h4>${Object.entries(list.filter(r=>!r.found).reduce((a,r)=>(a[r.from]=(a[r.from]||0)+1,a),{})).map(([f,k])=>`<div class="relic off"><i>?</i><div><b>${k} ismeretlen relikvia</b><p class="sub">${relicFrom(f)}</p></div></div>`).join('')}`:''}`
}
/** Életút: a család és minden fontos esemény, a legújabb elöl. */
let lifeAll=false;
function lifePath(){const c=S.career,f=c.family,list=lifeAll?c.life:c.life.slice(0,6),name={rank:'Pálya',birth:'Születés',family:'Család',patron:'Pártfogó',place:'Szolgálat',battle:'Csata',letter:'Levél',relic:'Relikvia'};
 return `<h3 style="margin-top:16px">Életutad</h3><div class="family"><span><small>A cohors itt szolgál</small><b>${esc(c.place)}</b></span><span><small>Feleséged</small><b>${esc(f.wife)||'még nincs'}</b></span><span><small>Gyermekeid</small><b>${f.children.map(k=>`${esc(k.name)} (${k.sex}, ${k.age} éves)`).join(', ')||'még nincsenek'}</b></span></div>
 <ol class="life">${list.map(e=>`<li class="${e.kind}"><small>${esc(e.date)} · ${name[e.kind]||''}</small>${esc(e.text)}</li>`).join('')}</ol>${c.life.length>6?`<button class="small" onclick="lifeAll=!lifeAll;command()">${lifeAll?'Csak a legutóbbiak':`Teljes életút (${c.life.length})`}</button>`:''}`}
/** Karrier Rómában: rang, hírnév, levelek, pártfogó. */
const COSTS={gold:'arany',csp:'CSP',supplies:'láda ellátmány',log:'farönk'},GAINS={fame:'hírnév',gold:'arany',morale:'morál mindenkinek',xp:'parancsnoki XP'};
function careerParts(){
 const R=S.rules,c=S.career,rank=R.ranks[c.rank],next=R.ranks[c.rank+1],ready=next&&c.fame>=next.fame,L=c.letter,F=R.fame,stock=k=>k==='gold'||k==='csp'?+S.state[k]:+itemBySlug(k).qty,list=(o,names,sign)=>Object.entries(o).map(([k,n])=>k==='gold'?sign+moneyText(n):`${sign}${n} ${names[k]}`).join(', ');
 const letter=(L,offer)=>`<div class="card letter ${offer?'offer':''}"><div class="eyebrow">${L[3]}</div><h3>${esc(L[0])}</h3><p>${esc(L[1])}</p><div class="answers">${L[2].map(([text,cost,gain],i)=>`<button class="choice" onclick="doAct('career_answer',{choice:${i},offer:${offer}})" ${Object.entries(cost).some(([k,n])=>stock(k)<n)?'disabled':''}><span>${esc(text)}<small>${list(cost,COSTS,'−')||'nem kerül semmibe'}</small></span><b class="good">${list(gain,GAINS,'+')||'–'}</b></button>`).join('')}</div></div>`;
 return {top:`<h3 style="margin-top:16px">Karrier Rómában</h3><div class="card rank-card"><div class="title-row"><div><div class="eyebrow">${esc(rank.latin.toUpperCase())}</div><h2>${esc(rank.name)}</h2></div><div class="count-badge">${c.fame}<small>hírnév</small></div></div>
 ${next?`<p>Következő rang: <b>${esc(next.name)}</b> <small>(${esc(next.latin)})</small> · ${esc(next.perk)}</p>${bar((c.fame-rank.fame)/(next.fame-rank.fame)*100)}<small>${c.fame}/${next.fame} hírnév</small>${ready?stepButton('career:promotion',R.promotionCsp,'Folyamodvány a császárhoz',"doAct('career_promote')"):''}`:'<p class="good">Elérted a lovagrendi pálya csúcsát. Ennél magasabbra csak a testőrség parancsnoka jut.</p>'}</div>
 ${c.offer?letter(c.offer,1):''}${L?letter(L,0):'<p class="sub">Most nincs megválaszolatlan leveled. Néhány naponta új érkezik: Rómából, a pártfogódtól vagy a családodtól.</p>'}
 ${c.offer?'':'<p class="sub">Lakomákra és házassági ajánlatra nagyjából minden tizedik nap körül számíthatsz. Minél nagyobb a hírneved, annál előkelőbb ház keres meg.</p>'}
 `,rest:`${lifePath()}
 <h3 style="margin-top:16px">Pártfogód</h3><p class="sub">${c.rank<1?`Pártfogót az első előléptetésed után választhatsz, ${R.ranks[1].fame} hírnévtől.`:c.patron?`Válthatsz is, ${R.patronChange} hírnévért.`:'Válaszd ki, kinek a támogatására építed a pályádat. Az első választás ingyenes.'}</p><div class="grid">${Object.entries(R.patrons).map(([k,[name,who,effect]])=>`<div class="card ${c.patron===k?'chosen':''}"><h4>${esc(name)}</h4><small>${esc(who)}</small><p class="good">${esc(effect)}</p>${c.patron===k?'<span class="pill ok">✓ a pártfogód</span>':`<button class="small" onclick="doAct('career_patron',{patron:'${k}'})" ${c.rank<1||c.patron&&c.fame<R.patronChange?'disabled':''}>Őt választom</button>`}</div>`).join('')}</div>
 <h3 style="margin-top:16px">A lovagrendi pálya</h3><ol class="ranks">${R.ranks.map((x,i)=>`<li class="${i<c.rank?'past':i===c.rank?'now':''}"><b>${esc(x.name)}</b> <small>${esc(x.latin)} · ${x.fame} hírnév</small><br>${esc(x.perk)}</li>`).join('')}</ol>
 <p class="sub">Hírnév jár: küldetésért ${F.quest}, visszavert betörésért ${F.raid}, lezárt hadjáratért ${F.campaign}, teljesített kérésért ${F.request}, leszerelő veteránért ${F.veteran}.</p>`}
}
/** A karakterlapon elöl a rang és a megválaszolandó levelek, az életút után a pártfogó és a rangsor. */
const careerLetters=()=>careerParts().top,careerPath=()=>careerParts().rest;
/** [KÜLDETÉSEK] Saját oldal a főmenüben. */
function quests(){view('Küldetések',`<div class="panel">${urgentBox()}${sagaBox()}<h2>Róma küldetései</h2><p class="sub">Fogadd el, ami belefér a hetedbe, és ha teljesült, itt vedd át a jutalmat. Nehezebb feltétellel is vállalhatod, jobb fizetségért.</p>${questList()}${back()}</div>`)}
const giveList=o=>Object.entries(o).map(([k,n])=>{const i=itemBySlug(k);return `<span class="need ${+i.qty>=n?'ok':'missing'}"><img src="${asset(i.image)}" alt="">${esc(i.name)} ${i.qty}/${n}</span>`}).join('');
const giveOk=o=>!o||Object.entries(o).every(([k,n])=>+itemBySlug(k).qty>=n);
const onTrip=()=>S.journey.status==='active'||S.encounters.length>0;
/** Mit kell tenni egy számláló feladatért: [lépések, a gomb felirata]. */
function taskGuide(kind){
 const trip=onTrip(),road=`Már úton vagytok: ${esc(S.route?.name||'')}, ${S.journey.step}/${S.route?.csp||10} állomás.`,go4='Válassz egy szakaszt, amelyben legalább négy bevethető katona van itthon, és indítsd el.';
 return {
  trip:[trip?[road,'Menjetek végig rajta. Az utolsó állomás után ez a feladat is kész.']:['Válassz egy erdei vagy hegyi ösvényt. A legrövidebb is megfelel.',go4,'Lépkedj végig az állomásokon, mindegyik 1 CSP. Az utolsó után ez a feladat is kész.'],trip?'Vissza az útra':'Ösvény választása'],
  hunt:[trip?[road,'Ha állat állja el az utat, győzzétek le. Minden legyőzött állat számít.']:['Válassz egy erdei vagy hegyi ösvényt. A hosszabbakon több az állat.',go4,'Ha állat állja el az utat, győzzétek le. Több út is összeadódik.'],trip?'Vissza az útra':'Ösvény választása'],
  long:[trip?[road,'Csak a veszélyes, 15 állomásos ösvény számít.']:['Válaszd a veszélyes, 15 állomásos ösvényt.',go4,'Menjetek végig rajta.'],trip?'Vissza az útra':'Ösvény választása'],
  wood:[['A gomb megnyit egy felderített erdőt a térképen.',`Válaszd ki, kik vágjanak fát: minél többen mennek, annál többet hoznak. ${S.rules.woodcut.csp} CSP kell hozzá.`,'Amikor hazaérnek a fával, a feladat kész.'],'Erdő megnyitása'],
  explore:[['A gomb megnyit egy közeli, még ismeretlen hexát a térképen.','Küldj oda egy szakaszt.','Amikor odaértek és a hexa feltárul, a feladat kész.'],'Ismeretlen hexa megnyitása'],
  drill:[['Nyisd meg a Gyakorlóteret.','Válassz szakaszt és gyakorlatot. Minden elvégzett gyakorlat egynek számít.'],'Gyakorlótér megnyitása'],
  wolf:[trip?[road,'Csak a legyőzött farkasok számítanak.']:['Válassz olyan ösvényt, amelynek a képén farkas látható. Télen máshol is gyakoribbak.',go4,'Győzzétek le a farkasokat. Több út is összeadódik.'],trip?'Vissza az útra':'Ösvény választása'],
  boar:[trip?[road,'Csak a legyőzött vaddisznók számítanak.']:['Válassz olyan ösvényt, amelynek a képén vaddisznó látható. Tavasszal és ősszel máshol is gyakoribbak.',go4,'Győzzétek le a vaddisznókat. Több út is összeadódik.'],trip?'Vissza az útra':'Ösvény választása'],
  mountain:[trip?[road,'Csak a végigjárt hegyi ösvény számít.']:['Válassz egy hegyi ösvényt.',go4,'Menjetek végig rajta.'],trip?'Vissza az útra':'Hegyi ösvények'],
  mine:[['A gomb megnyit egy ismert hegyet a térképen.',`Válaszd ki, kik menjenek bányászni. ${S.rules.mine.csp} CSP kell hozzá.`,'Amikor hazaérnek, a feladat kész.'],'Hegy megnyitása'],
  field:[['A gomb megnyit egy szomszédos mezőt a térképen.',`Válaszd ki, ki dolgozzon ott. ${S.rules.field.csp} CSP kell hozzá.`,'Amikor hazaérnek, egy földmunka kész.'],'Mező megnyitása'],
  raid:[['A betörés magától jön, az őrszemek előre jelzik.','Verjétek vissza.'],'Védelem megnyitása'],
  envoy:[['Nyisd meg a Diplomáciát.','Küldj követet egy szomszédhoz.'],'Diplomácia megnyitása'],
  aid:[['Nyisd meg a Diplomáciát.','Teljesítsd egy szomszéd kérését. Ha most nincs, néhány naponta érkezik.'],'Diplomácia megnyitása'],
  build:[['Nyisd meg az Építőudvart.','Fejlessz ott egy épületet, vagy építs védművet a kapunál.'],'Építőudvar megnyitása'],
  forge:[['Nyisd meg a Kovácsműhelyt.','Készíts vagy fejlessz bármit.'],'Kovácsműhely megnyitása']
 }[kind]
}
const nearestHex=list=>{const h=S.mapCells.find(c=>+c.is_home===1);return list.sort((a,b)=>hexDistance(a,h)-hexDistance(b,h))[0]};
/** A térkép egy hexájára áll, és ott rögtön megnyitja a menü kívánt lépését. */
function openHexMenu(h,step){mapHome=S.mapCells.find(c=>+c.is_home===1)||mapHome;mapMenu=null;if(page==='map2')page='';showHex(h.q,h.r);const b=$('#map').getBoundingClientRect();openMapMenu(h,{clientX:b.left+b.width/2,clientY:b.top+b.height/2});if(mapMenu)menuStep(step)}
/** Oda visz, ahol a feladatot el lehet végezni, nem csak a térképre. */
function taskGo(kind){
 const cells=S.mapCells.filter(c=>+c.discovered===1).map(c=>({...c,q:+c.q,r:+c.r})),free=c=>!S.workCrews.some(w=>+w.q===c.q&&+w.r===c.r)&&!isCamp(c);let h;
 if(ROAD_TASKS.includes(kind)){const want=kind==='mountain'?x=>x.place==='mountain':['wolf','boar'].includes(kind)?x=>x.animal===kind:null;if(want)for(const [k,l] of Object.entries(S.routes)){const x=l.find(x=>want(x)&&!x.wait);if(x){forestHex=k;forestKind=x.kind;break}}if(kind==='long'){const k=Object.entries(S.routes).find(([,l])=>l.some(x=>x.kind==='long'&&!x.wait));if(k)forestHex=k[0],forestKind='long'}return go('forest')}
 if(kind==='wood'&&(h=nearestHex(cells.filter(c=>c.terrain==='forest'&&free(c)))))return openHexMenu(h,'wood');
 if(kind==='mine'&&(h=nearestHex(cells.filter(c=>c.terrain==='mountain'&&free(c)))))return openHexMenu(h,'mine');
 if(['envoy','aid'].includes(kind))diploTab='garrisons';
 if(kind==='field'&&(h=nearestHex(cells.filter(c=>c.terrain==='plains'&&free(c)&&homeNear(c)))))return openHexMenu(h,'field');
 if(kind==='explore'){mapCells=new Map(S.mapCells.map(x=>[`${x.q},${x.r}`,x]));const known=new Set(cells.map(c=>`${c.q},${c.r}`)),list=[...homeEdge()].filter(k=>!known.has(k)).map(k=>{const [q,r]=k.split(',').map(Number);return {q,r}}).filter(c=>inGrid(c.q,c.r)&&!isSea(c.q,c.r)&&!S.mapExpeditions.some(e=>+e.q===c.q&&+e.r===c.r));if(h=nearestHex(list))return openHexMenu(h,'explore')}
 go(QUEST_LOOK[kind]?.[1]||'map2')
}
const homeNear=c=>{const h=S.mapCells.find(x=>+x.is_home===1);return hexDistance(c,{q:+h.q,r:+h.r})===1};
const GIVE_FROM={log:['favágással szerezhető, vagy megvehető a piacon','wood','Favágás'],supplies:['földmunkával termelhető a helyőrség melletti mezőn','field','Földmunka'],rope:['megvehető a piacon','store','Piac'],brushwood:['favágásból is jön, vagy megvehető a piacon','wood','Favágás'],iron_ore:['bányászattal szerezhető, vagy megvehető a piacon','mine','Bányászat'],coal:['bányászattal szerezhető, vagy megvehető a piacon','mine','Bányászat'],backpack:['megvehető a piacon','store','Piac'],gem:['bányászat közben kerülhet elő','mine','Bányászat']};
const giveGo=k=>GIVE_FROM[k][1]==='store'?"go('store')":`taskGo('${GIVE_FROM[k][1]}')`;
/** Egy feladat állása: mit kell tenni, hol tart, és egy gomb, amely pontosan oda visz. */
function taskWork(t,job,action){
 const box=(steps,rest)=>`<div class="todo-box"><b>Teendő</b>${steps.length>1?`<ol>${steps.map(x=>`<li>${x}</li>`).join('')}</ol>`:`<p>${steps[0]}</p>`}${rest}</div>`;
 if(t.goal){
  if(t.ready)return box(['Megvan, amit kértek. Vedd át a jutalmat.'],`<div class="q-task"><b>✓ ${t.progress}/${t.goal}</b><span>${esc(t.unit)}</span>${bar(100)}<button class="primary" onclick="doAct('${action}')">Kész, tovább</button></div>`);
  const [steps,label]=taskGuide(t.kind);return box(steps,`<div class="q-task"><b>${t.progress}/${t.goal}</b><span>${esc(t.unit)}</span>${bar(t.progress/t.goal*100)}<button class="primary" onclick="taskGo('${t.kind}')">${label}</button></div><p class="sub">Csak az számít, ami a feladat megkapása után történik.</p>`)
 }
 if(t.give){
  const miss=Object.entries(t.give).filter(([k,n])=>+itemBySlug(k).qty<n);
  return box([miss.length?'Szerezd meg, ami hiányzik, aztán add át innen.':'Minden megvan a raktárban. Add át, és kész.'],`<div class="q-task"><div class="needs">${giveList(t.give)}</div><button class="primary" onclick="doAct('${action}')" ${miss.length?'disabled':''}>Átadom</button></div>${miss.map(([k,n])=>`<p class="sub">Hiányzik ${n-+itemBySlug(k).qty} ${esc(itemBySlug(k).name.toLowerCase())}: ${GIVE_FROM[k][0]}. <button class="linkish" onclick="${giveGo(k)}">${GIVE_FROM[k][2]}</button></p>`).join('')}`)
 }
 return box([`Ezt itt helyben végzed el: nyomd meg a gombot ${t.csp} alkalommal, mindegyik 1 CSP. Nem kell egyszerre.`],stepButton(job,t.csp,'Nekilátok',`doAct('${action}')`))
}
/** Az ösvényválasztó tetején: melyik feladatért érdemes most elindulni. */
function tripReasons(){
 const l=[S.saga?.goal&&!S.saga.ready&&[S.saga.kind,`Történet, ${S.saga.title}`,S.saga],S.urgent?.goal&&!S.urgent.ready&&[S.urgent.task,`Sürgős hír, ${S.urgent.title}`,S.urgent],...S.quests.filter(q=>q.status==='accepted'&&!q.done).map(q=>[q.kind,`Küldetés, ${q.title}`,q])].filter(x=>x&&ROAD_TASKS.includes(x[0]));
 return l.length?`<div class="message tip"><b>Ezekhez kell most ösvényt járni</b><p>${l.map(([k,n,t])=>`${esc(n)}: <b>${t.progress}/${t.goal}</b> ${esc(t.unit)}${k==='long'?' (csak a veszélyes ösvény számít)':''}`).join('<br>')}</p></div>`:''
}
/** Sürgős hír egy szomszédtól: egy-két napig él. */
function urgentBox(){
 const u=S.urgent;if(!u)return '';const g=u.gain;
 return `<div class="urgent"><div class="title-row"><div class="eyebrow">SÜRGŐS HÍR · ${esc(u.name)}</div><span class="pill">⌛ ${timer(u.until_at)}</span></div><h3>${u.title}!</h3><p>„${u.text}”</p><div class="q-pay"><span>${COIN} ${money(u.gold)}</span><span class="good">+${g.relation} kapcsolat</span><span>❦ ${g.fame} hírnév</span><span>${g.plan}% eséllyel tervlap</span></div>${taskWork({...u,kind:u.task},'urgent:'+u.until,'urgent_help')}<p class="sub">Ha nem válaszolsz időben: <b class="bad">−${-g.ignored} kapcsolat</b>. Ha megüzened, hogy nem tudsz segíteni: −${-g.declined}. <button class="linkish" onclick="ask('Nemet mondasz?','${esc(u.name)} csalódni fog: −${-g.declined} kapcsolat.','Megüzenem',()=>doAct('urgent_decline'))">Most nem tudok segíteni</button></p></div>`
}
const SAGA_GAINS={fame:'hírnév',morale:'morál mindenkinek',xp:'XP minden katonának',relation:'kapcsolat a legközelebbi szomszéddal',supplies:'láda ellátmány'};
const sagaGain=(g,smithy)=>[g.plan?(smithy?'egy tervlap':'egy tervlap, amíg nincs kovácsműhely, helyette 1 arany 50 ezüst'):'',g.gold?'+'+moneyText(g.gold):'',...Object.entries(SAGA_GAINS).filter(([k])=>g[k]).map(([k,n])=>`${g[k]<0?'−':'+'}${Math.abs(g[k])} ${n}`)].filter(Boolean).join(', ');
/** Történet: egymásra épülő feladatok, a végén döntéssel. */
function sagaBox(){
 const s=S.saga;if(!s)return `<div class="saga off"><b>${padlock} Történetek</b><p class="sub">A parancsnok ${S.rules.sagaLevel}. szintjétől hosszabb történetekbe is belekezdhetsz, amelyek végén te döntesz.</p></div>`;
 if(s.wait)return `<div class="saga off"><b>Történetek</b><p class="sub">Most csend van a környéken. ${s.wait} nap múlva újra történik valami.</p></div>`;
 if(s.step<0)return `<div class="saga"><div class="eyebrow">ÚJ TÖRTÉNET</div><h3>${s.title}</h3><p>${s.text}</p><p class="sub">Négy feladat jön egymás után, mindegyik végén pénzzel. A végén te döntöd el, hogyan záruljon a történet. Nincs határideje.</p><div class="btnrow"><button class="primary" onclick="doAct('saga_start')">Utánajárok</button></div></div>`;
 return `<div class="saga"><div class="eyebrow">TÖRTÉNET</div><h3>${s.title}</h3><ol class="saga-steps">${s.steps.map((n,i)=>`<li class="${i<s.step?'past':i===s.step?'now':''}">${i<s.step?`✓ ${n}`:i===s.step?`${i+1}. ${n}`:`${i+1}. feladat`}</li>`).join('')}<li class="${s.end?'now':''}">Döntés</li></ol>${s.end?`<p>${s.end}</p><div class="answers">${s.ends.map((e,i)=>`<button class="choice" onclick="ask('${e.name}?','${e.text} A döntés végleges.','Így legyen',()=>doAct('saga_choose',{choice:${i}}))"><span>${e.name}<small>${e.text}</small></span><b class="good">${sagaGain(e.gain,s.smithy)}</b></button>`).join('')}</div>`:`<h4>${s.step+1}. feladat a ${s.steps.length}-ből: ${s.name}</h4><p>${s.story}</p><p class="sub">Jutalom ezért a lépésért: ${COIN} ${money(s.gold)}, 1 parancsnoki XP.</p>${taskWork(s,`saga:${s.key}:${s.step}`,'saga_step')}`}</div>`
}
/** Elfogadás előtt kiválasztható a nehézség. */
function pickQuest(id){
 const q=S.quests.find(x=>+x.id===id);
 openModal(`<div class="eyebrow">KÜLDETÉS VÁLLALÁSA</div><h2>${esc(q.title)}</h2><p>${esc(q.text)} <b>${q.goal} ${esc(q.unit)}</b></p>${Object.entries(q.levels).map(([k,l])=>`<button class="choice level-${k}" onclick="closeModal();doAct('quest_accept',{id:${id},level:'${k}'})"><span>${l.name}<small>${l.text}${l.broken?'<br>'+l.broken:''}</small></span><b class="good">${money(l.gold)}${l.plan?`<br><small>${l.plan}% tervlap</small>`:''}</b></button>`).join('')}<div class="btnrow"><button onclick="closeModal()">Mégse</button></div>`)
}
/** Róma küldetései egy listában: elöl, ami folyamatban van, a végén, ami még zárva. */
const QUEST_LOOK={trip:['♣','map2'],hunt:['➶','map2'],drill:['⚔','training'],wood:['⚒','map2'],explore:['✥','map2'],long:['☠','map2'],horses:['♞','stable'],campaign:['⚑','campaign'],field:['☘','map2'],mine:['◆','map2'],mountain:['▲','forest'],wolf:['➶','forest'],boar:['➶','forest'],raid:['⚔','defence'],envoy:['✉','diplomacy'],aid:['♥','diplomacy'],build:['⌂','buildings'],forge:['✶','smithy'],grain:['▣','store'],timber:['▣','store'],ore:['▣','store'],ropes:['▣','store'],brush:['▣','store'],coal:['▣','store']},ROAD_TASKS=['trip','hunt','long','mountain','wolf','boar'];
function questList(){
 const on=S.quests.filter(q=>q.status==='accepted').length,max=S.rules.questLimit,full=on>=max;
 return `<div class="quest-head"><b>Elfogadott küldetések: ${on}/${max}</b><small>${full?'Megtelt. Fejezz be vagy adj fel egyet, hogy újat vállalhass.':`Még ${max-on} küldetést vállalhatsz.`}</small></div><div class="quest-week"><span aria-hidden="true">⌛</span><div><b>Új küldetések ${timer(S.state.quests_at)} múlva</b><small>Róma hetente megtölti a táblát: a teljesített és az egy hete el nem fogadott küldetések helyére mások jönnek. Amit elfogadtál, megmarad.</small></div></div><div class="quests">${S.quests.map(q=>{
  const acc=q.status==='accepted',claimed=q.status==='claimed',[icon]=QUEST_LOOK[q.kind];
  return `<article class="q-row ${q.done?'done':acc?'on':claimed||q.lock?'off':''}"><div class="q-icon" aria-hidden="true">${q.lock?'<svg class="ic"><use href="#i-lock"/></svg>':icon}</div><div><b>${esc(q.title)}</b>${claimed?`<p>Teljesítve. A helyére ${timer(q.next_at)} múlva új küldetés jön.</p>`:`<p>${q.lock?`Megnyílik ezzel: ${S.locks[q.lock].name}${S.locks[q.lock].xp?` (${S.locks[q.lock].xp} parancsnoki XP)`:''}.`:esc(q.text)}${q.give&&!q.lock?` <small>Az átvételkor ${q.goal} ${esc(itemBySlug(q.give).name.toLowerCase())} kerül ki a raktárból.</small>`:''}</p>${acc&&q.level!=='plain'?`<p><span class="pill ${+q.failed?'':'lead'}">${q.levels[q.level].name}</span> ${+q.failed?`<b class="bad">A vállalás nem sikerült.</b> ${q.levels[q.level].broken.replace('Ha nem sikerül, a','A')}`:q.done?'<b class="good">Sikerült a vállalás!</b>':q.levels[q.level].text+(q.deadline_at?` Még ${timer(q.deadline_at)}.`:'')}</p>`:''}<div class="q-pay"><span>${COIN} ${money(acc?(+q.failed?(q.level==='honor'?Math.round(q.levels.plain.gold/2):q.levels.plain.gold):q.levels[q.level].gold):q.levels.plain.gold)}</span><span>★ ${q.xp} parancsnoki XP</span><span>❦ ${q.fame} hírnév</span></div>`}</div>
  <div class="q-side">${claimed?'<span class="pill ok">✓ Kifizetve</span>':q.lock?'':`<span class="q-count" title="${q.goal} ${esc(q.unit)}">${q.progress}/${q.goal}</span>${q.done?`<button class="q-btn yes" onclick="doAct('quest_claim',{id:${q.id}})" title="Jutalom átvétele" aria-label="Jutalom átvétele: ${esc(q.title)}">✓</button>`:acc?`${q.give?`<button class="small" onclick="${giveGo(q.give)}">${GIVE_FROM[q.give][2]}</button>`:`<button class="small" onclick="taskGo('${q.kind}')">${taskGuide(q.kind)?.[1]||(q.kind==='horses'?'Istálló megnyitása':'Hadjáratok megnyitása')}</button>`}<button class="q-btn no" onclick="ask('Lemondasz a küldetésről?','Az eddigi haladás elvész.${q.level==='honor'?' Becsületbeli vállalás volt: 5 hírnevet is veszítesz.':''}','Igen, lemondok róla',()=>doAct('quest_drop',{id:${q.id}}))" title="Lemondás" aria-label="Lemondás: ${esc(q.title)}">✕</button>`:`<button class="primary small" onclick="pickQuest(${q.id})" ${full?'disabled':''}>Elfogadom</button>`}`}</div></article>`}).join('')}</div>`
}

// [LAKATOK] Ami még zárva van: fölötte az egérrel súgó, kattintásra magyarázat, nyitáskor ablak.
const PAGE_LOCK={research:'research',stable:'stable',smithy:'smithy',diplomacy:'diplomacy',campaign:'campaign'},padlock='<svg class="ic lock-ic" aria-label="Zárva"><use href="#i-lock"/></svg>';
const shut=k=>!!S?.locks[k]&&!S.locks[k].open;
const lockNeed=k=>S.locks[k].xp?`Összesen ${S.locks[k].xp} parancsnoki XP nyitja meg. Most ${S.commander.total} van, még ${Math.max(0,S.locks[k].xp-S.commander.total)} kell.`:S.locks[k].how+(k==='leader'?` Most a Gyakorlótér ${levelOf('training')}. szintű, a legjobb katonád ${Math.max(0,...S.soldiers.map(s=>+s.level))}. szintű.`:'');
const levelOf=k=>+(S.buildings.find(b=>b.building_key===k)?.level||0);
const lockCard=(k,name)=>`<button class="lock-card" data-lock="${k}" onclick="lockInfo('${k}')"><svg class="ic"><use href="#i-lock"/></svg><span><b>${name||S.locks[k].name}</b><small>${lockNeed(k)}</small></span></button>`;
const lockHow=k=>`<p>${S.locks[k].text}</p><div class="message tip"><b>${lockNeed(k)}</b>${S.locks[k].xp?bar(Math.min(100,S.commander.total/S.locks[k].xp*100)):''}</div>${S.locks[k].xp?'<p class="sub">Parancsnoki XP jár a végigjárt ösvényekért (a hosszabbért több), a küldetésekért (1–3), a felderített területekért, a befejezett gyakorlatokért és a győzelmekért (1-1).</p>':''}`;
/** A legközelebbi lakat, hogy mindig látszódjon, miért érdemes ma is tenni valamit. */
const nextLock=()=>Object.entries(S.locks).filter(([,l])=>!l.open&&l.xp).sort((a,b)=>a[1].xp-b[1].xp)[0];
const nextLockCard=()=>{const n=nextLock();if(!n)return '';const [k,l]=n;return `<section class="panel next-lock"><h3>Következő újdonság</h3><button class="lock-card" data-lock="${k}" onclick="lockInfo('${k}')"><svg class="ic"><use href="#i-lock"/></svg><span><b>${l.name}</b><small>${S.commander.total}/${l.xp} parancsnoki XP</small>${bar(Math.min(100,S.commander.total/l.xp*100))}</span></button></section>`};
function lockInfo(k){hideTip();openModal(`<div class="unlock"><svg class="big-lock" viewBox="0 0 24 24"><use href="#i-lock"/></svg><h2>${S.locks[k].name}</h2></div>${lockHow(k)}<div class="btnrow"><button class="primary" onclick="closeModal();go('${k==='leader'?'training':k==='palisade'?'camp':k==='focus'?'officers':'map2'}')">${k==='leader'?'Irány a Gyakorlótér':k==='focus'?'Irány a Tisztikar':k==='palisade'?'Vissza a helyőrségbe':'Irány a térkép'}</button><button onclick="closeModal()">Értem</button></div>`)}
function lockPage(k){view(S.locks[k].name,`<div class="panel lock-page"><div class="unlock"><svg class="big-lock" viewBox="0 0 24 24"><use href="#i-lock"/></svg><h2>Még zárva van</h2></div>${lockHow(k)}${k==='diplomacy'?'<button onclick="openNews()">Eddigi hírek</button>':''}${back()}</div>`)}
/** Ami az utolsó megnyitás óta kinyílt. Más ablakot nem zavar meg: megvárja, amíg bezárod. */
function showUnlocks(){
 if(!S||letterBusy)return;if(!digestShown&&$('#modal').hidden){digestShown=true;if(S.digest)return openDigest()}const post=$('#modal').hidden&&mailWaiting()[0];if(post)return void openLetter(post.id);
 if(S?.relicNews.length&&$('#modal').hidden){const r=S.relicList.find(x=>x.key===S.relicNews[0]);S.relicNews=[];api('relic_seen').catch(()=>{});if(r?.found)return openModal(`<div class="unlock"><div class="eyebrow">RITKA RELIKVIA</div><div style="font-size:58px;line-height:1.1;color:#c98a12" aria-hidden="true">✧</div><h2>${esc(r.name)}</h2><p>${esc(r.text)}</p><p><b class="good">${relicGain(r)}</b></p><p class="sub">${esc(r.origin)}. ${r.slot?'Az oltárra került, már hat.':'Az oltár tele van, ezért a ládába került.'}</p></div><div class="btnrow"><button class="primary" onclick="closeModal()">Megőrizzük</button><button onclick="commanderTab='relics';closeModal();go('command')">Relikviák</button></div>`)}

 if(!S?.unlockNews.length||!$('#modal').hidden)return;let list=S.unlockNews;S.unlockNews=[];api('unlock_seen').catch(()=>{});
 if(list.includes('palisade')&&S.raid.coming?.demo)return raidAlarm();
 openModal(`<div class="unlock"><svg class="big-lock" viewBox="0 0 24 24"><path d="M15.500 11V5.800a4.500 4.500 0 0 0-9 0v1.700" fill="none" stroke="#5d3a08" stroke-width="4" stroke-linecap="round"/><path d="M15.500 11V5.800a4.500 4.500 0 0 0-9 0v1.700" fill="none" stroke="#d8dde0" stroke-width="2" stroke-linecap="round"/><rect x="2.500" y="10.500" width="17" height="12" rx="2" fill="#8dbb54" stroke="#3c5a1c" stroke-width="1.500"/><path d="m7 16.500 3 3 5.500-5.500" fill="none" stroke="#fff" stroke-width="2.200" stroke-linecap="round"/></svg><h2>${list.length>1?'Új lehetőségek nyíltak meg!':'Új lehetőség nyílt meg!'}</h2>${list.map(k=>`<button class="choice" onclick="openUnlocked('${k}')"><span><b>${S.locks[k].name}</b><small>${S.locks[k].text}</small></span><b>›</b></button>`).join('')}</div><div class="btnrow"><button class="primary" onclick="closeModal()">Rendben</button></div>`)
}
function openUnlocked(k){closeModal();if(['leader','doctor'].includes(k))return schoolGo(k);if(['recruit','doctrine'].includes(k))trainingTab=k;if(['career','decree'].includes(k))commanderTab={career:'story',decree:'decrees'}[k];if(k==='focus')officersTab='goals';if(k==='diplomacy')diploTab='garrisons';page===S.locks[k].page?render():go(S.locks[k].page)}
const hideTip=()=>{$('#tip').hidden=true};
document.addEventListener('pointerover',e=>{const el=e.pointerType==='mouse'&&e.target.closest?.('[data-lock]');if(!el||!S?.locks[el.dataset.lock])return hideTip();const k=el.dataset.lock,t=$('#tip'),b=el.getBoundingClientRect();t.innerHTML=`<b>${S.locks[k].name}: zárva</b>${lockNeed(k)}`;t.hidden=false;const right=b.right+10+t.offsetWidth<innerWidth;t.style.left=Math.max(8,right?b.right+10:Math.min(b.left,innerWidth-t.offsetWidth-8))+'px';t.style.top=Math.max(8,Math.min(right?b.top:b.bottom+8,innerHeight-t.offsetHeight-8))+'px'});

// [FELSZERELÉS] Tárgy a raktárból a helyére húzva vagy rákattintva; a helyéről a raktárba húzva lekerül.
function commanderGear(eq){
 const area={head:'head',main_hand:'main',off_hand:'off',body:'body',feet:'feet',ring:'ring',accessory:'acc'},bag=S.items.filter(i=>+i.qty>0&&i.slots.length);
 return `<div class="doll">${commanderFigure(eq)}${SLOTS.map(([id,label])=>{const i=eq.get(id);return `<div class="doll-cell" style="grid-area:${area[id]}"><button class="doll-slot ${i?'filled':''}" data-slot="${id}" draggable="${!!i}" ondragstart="dragGear(event,'slot:${id}')" ondragend="dragEnd()" ondragover="event.preventDefault()" ondrop="dropGear(event,'${id}')" onclick="openCommanderGear('${id}','${label}')" title="${label}${i?': '+esc(i.name):', üres'}" aria-label="${label}${i?': '+esc(i.name):', üres'}">${i?`<img src="${asset(i.image)}" alt="" draggable="false">`:`<small>${label}</small>`}</button>${i?`<button class="doll-off" onclick="doAct('commander_unequip',{slot:'${id}'})" aria-label="${esc(i.name)} levétele" title="Vissza a raktárba">×</button>`:''}</div>`}).join('')}</div>
 <h4 style="margin-top:14px">Raktár</h4><p class="sub">Húzd a tárgyat a helyére, vagy kattints rá.</p><div class="bag" ondragover="event.preventDefault()" ondrop="dropGear(event,'')">${bag.map(i=>`<button class="bag-item" draggable="true" ondragstart="dragGear(event,'item:${i.id}')" ondragend="dragEnd()" onclick="wearGear(${i.id})" title="${esc(i.name)}: ${bonusText(i.bonus)||'nincs bónusza'}" aria-label="${esc(i.name)} felvétele"><img src="${asset(i.image)}" alt=""><em>${i.qty}</em></button>`).join('')}${'<i></i>'.repeat(Math.max(0,8-bag.length))}</div>`
}
function dragGear(ev,what){ev.dataTransfer.setData('text/plain',what);const [kind,id]=what.split(':'),fits=kind==='item'?S.items.find(i=>+i.id===+id).slots:[];document.querySelectorAll('.doll-slot').forEach(b=>b.classList.toggle('can',fits.includes(b.dataset.slot)));$('.bag').classList.toggle('can',kind==='slot')}
function dragEnd(){document.querySelectorAll('.can').forEach(b=>b.classList.remove('can'))}
function dropGear(ev,slot){ev.preventDefault();const [kind,id]=ev.dataTransfer.getData('text/plain').split(':');dragEnd();if(kind==='slot'&&!slot)return doAct('commander_unequip',{slot:id});if(kind!=='item'||!slot)return;
 const item=S.items.find(i=>+i.id===+id);if(!item?.slots.includes(slot))return toast('Ez a tárgy nem oda való.',true);doAct('commander_equip',{item_id:id,slot})}
function wearGear(id){const worn=S.commanderEquipment.map(x=>x.slot),slots=S.items.find(i=>+i.id===id).slots;doAct('commander_equip',{item_id:id,slot:slots.find(s=>!worn.includes(s))||slots[0]})}
/** Rajzolt római tiszt; a kard, a vért és a sisak a tényleges felszerelést követi. */
function commanderFigure(eq){
 const mail=eq.get('body'),sword=eq.get('main_hand'),shield=eq.get('off_hand'),skin='#c99a6e',metal='#c79a4f';
 return `<svg class="commander-figure" viewBox="0 0 170 250" role="img" aria-label="A parancsnok alakja"><defs><linearGradient id="cape" x1="0" x2="1"><stop offset="0" stop-color="#6b211a"/><stop offset=".5" stop-color="#a8382a"/><stop offset="1" stop-color="#5b1b15"/></linearGradient><linearGradient id="cuirass" x1="0" x2="1"><stop offset="0" stop-color="${mail?'#8b6a35':'#7a4a32'}"/><stop offset=".45" stop-color="${mail?'#e6c27a':'#a5694a'}"/><stop offset="1" stop-color="${mail?'#76582b':'#5f3726'}"/></linearGradient></defs>
 <ellipse cx="85" cy="240" rx="52" ry="7" fill="#0006"/><path d="M58 66 Q40 150 34 222 Q85 238 136 222 Q130 150 112 66Z" fill="url(#cape)"/>
 <path d="M68 168h14v56H70zM88 168h14l-2 56H88z" fill="${skin}"/><path d="M68 192h14v32H69zM88 192h14l-1 32H88z" fill="${metal}"/><path d="M64 224h19v9H62zM87 224h19l2 9H87z" fill="${eq.get('feet')?'#5a3820':'#7b5a3c'}"/>
 <path d="M59 148h52l5 30H54z" fill="#8f2f24"/><path d="M58 146h9v30h-9zM70 146h8v32h-8zM81 146h8v33h-8zM92 146h8v32h-8zM103 146h9v30h-9z" fill="#6a4427" stroke="#c79a4f" stroke-width=".8"/>
 <path d="M42 82 34 128l9 3 14-38zM128 82l8 46-9 3-14-38z" fill="${skin}"/><path d="M55 74Q85 62 115 74L111 148Q85 158 59 148Z" fill="url(#cuirass)" stroke="#4d3718"/><path d="M85 78v66M66 100q10 10 18 2M104 100q-10 10-18 2M70 122h30" stroke="#4d3718" stroke-opacity=".55" fill="none" stroke-width="1.6"/><path d="M40 76Q50 64 63 72L58 94Q46 94 38 90ZM130 76Q120 64 107 72L112 94Q124 94 132 90Z" fill="${metal}" stroke="#4d3718"/><path d="M59 138h52v9H59z" fill="#54301b"/><circle cx="85" cy="142.500" r="5" fill="#e4c17b"/>
 <path d="M78 58h14v14H78z" fill="#b5875e"/><ellipse cx="85" cy="45" rx="15" ry="18" fill="${skin}"/><path d="M79 46h3M88 46h3M81 55q4 2 8 0" stroke="#4b3222" stroke-width="1.700" fill="none"/>
 <path d="M68 44Q66 22 85 21Q104 22 102 44L98 40Q85 32 72 40ZM68 42l5 22 5-2-4-20zM102 42l-5 22-5-2 4-20z" fill="${metal}" stroke="#5a411b"/><path d="M62 26Q85-4 108 26Q85 12 62 26Z" fill="#b8372a" stroke="#6b1d15"/>
 ${sword?'<g transform="rotate(16 36 130)"><path d="M33 132h6v62l-3 9-3-9z" fill="#d8dde0" stroke="#66717a"/><path d="M27 128h18v5H27z" fill="#c79a4f"/><path d="M33 116h6v12h-6z" fill="#54301b"/></g>':''}${shield?'<path d="M122 104h30v62q-15 12-30 0z" fill="#8f2f24" stroke="#e4c17b" stroke-width="3"/><circle cx="137" cy="137" r="7" fill="#e4c17b"/>':''}
 <circle cx="37" cy="131" r="6" fill="${skin}"/><circle cx="133" cy="131" r="6" fill="${skin}"/></svg>`
}
function openCommanderGear(slot,label){const list=S.items.filter(i=>+i.qty>0&&i.slots.includes(slot));openModal(`<h3>${esc(label)} · felszerelés</h3>${list.length?list.map(i=>`<button class="choice" onclick="closeModal();doAct('commander_equip',{item_id:${i.id},slot:'${slot}'})"><img src="${asset(i.image)}" alt=""><span>${esc(i.name)}<small>${bonusText(i.bonus)||'nincs bónusza'}</small></span><b>${i.qty} db</b></button>`).join(''):'<p class="sub">Ehhez a helyhez most nincs megfelelő tárgy a raktárban.</p>'}<div class="btnrow"><button onclick="closeModal()">Bezárás</button></div>`)}
const saveCommander=()=>doAct('save_commander',{name:S.commander.name,...Object.fromEntries(Object.keys(STATS).map(k=>[k,$('#cmd_'+k).value]))});
const saveRelic=n=>doAct('save_relic',{slot:n,relic_name:$('#relname'+n).value,description:$('#reldesc'+n).value,strength:$('#relstr'+n).value,defense:$('#reldef'+n).value});

// [LAKTANYA KÉPERNYŐ] Fent az alakulatok nagy kártyái, alattuk legfeljebb két megnyitott alakulat a katonáival.
let openSquads=[];
const orderOf=l=>S.rules.leaderOrders[S.squads.find(q=>+q.leader_id===+l.id)?.focus]||S.rules.leaderOrders.drill;
const leaderBonus=l=>String(Math.round((Math.min(25,5+l.intelligence*.5)+orderOf(l).attack*100)*10)/10).replace('.',',');
const lessonOf=id=>S.lessons.find(l=>+l.soldier_id===+id);
const trainName=kind=>({leader:'Vezetőképzés',groom:'Lovászképzés',doctor:'Orvosképzés',scholar:'Tudósképzés'}[kind]||'Tisztképzés');
const leaderOf=q=>S.soldiers.find(s=>+s.id===+q.leader_id);
const missionOf=id=>S.missions.find(m=>+m.soldier_id===+id);
const woundOf=id=>S.wounded.find(w=>+w.soldier_id===+id);
const officerOf=m=>S.rules.officers[String(m.mission_ref).replace('officer-','')];
/** Mit csinál most a katona, ha nem elérhető? */
function dutyText(x){const m=missionOf(x.id);if(!m)return '';const w=woundOf(x.id),t=S.trainings.find(t=>+t.soldier_id===+x.id),crew=m.mission_type==='work'&&S.workCrews.find(c=>+c.id===+m.mission_ref);
 if(w)return `${+w.serious?'Súlyos':'Könnyű'} sebesülés · felépül: ${timer(w.heals_at)}`;if(t)return `${trainName(t.kind)}en · még ${timer(t.finish_at)}`;if(lessonOf(x.id))return `Harcmodort gyakorol: ${S.rules.styles[lessonOf(x.id).style].title} · még ${timer(lessonOf(x.id).finish_at)}`;if(crew)return `${{field:'A földeken dolgozik',wood:'Fát vág',mine:'A hegyen bányászik'}[crew.kind]} · még ${timer(crew.return_at)}`;
 return {recruit_training:'Újoncot képez',post:m.mission_ref==='scholar'?'Tudós a Kutatósátorban':officerOf(m)?`${officerOf(m).name} a táborban`:'Kórházi orvos',aid:'Egy szomszéd helyőrségben segít',campaign:'Hadjáraton',map_expedition:'Felderítésen',forest_journey:S.journey.place==='mountain'?'A hegyen':'Az erdőben'}[m.mission_type]||'Úton'}
/** Ferde címke a katona neve és harcértéke között: mit csinál most, és meddig. */
function dutyWord(x){const m=missionOf(x.id);if(!m)return [''];const w=woundOf(x.id),t=S.trainings.find(t=>+t.soldier_id===+x.id),crew=m.mission_type==='work'&&S.workCrews.find(c=>+c.id===+m.mission_ref),trip=m.mission_type==='map_expedition'&&S.mapExpeditions.find(e=>e.q+':'+e.r===m.mission_ref),aid=m.mission_type==='aid'&&S.requests.find(r=>+r.id===+m.mission_ref),camp=m.mission_type==='campaign'&&S.assignments.find(a=>+a.id===+m.mission_ref);
 return w?[+w.serious?'Súlyos seb':'Sebesült',timer(w.heals_at),'hurt']:t||lessonOf(x.id)?['Tanul',timer((t||lessonOf(x.id)).finish_at),'home']:crew?[{field:'Földeken',wood:'Favágáson',mine:'Bányában',camp:'Rajtaütésről'}[crew.kind],timer(crew.return_at),'work']:trip?['Felderít',timer(trip.return_at)]:aid?['Kisegít',timer(aid.return_at)]:camp?['Hadjáraton',esc(camp.province_name)]:({recruit_training:['Kiképző','újoncot tanít','home'],post:m.mission_ref==='scholar'?['Tudós','a sátorban','home']:officerOf(m)?[officerOf(m).name,'a táborban','home']:['Orvos','a kórházban','home'],forest_journey:[S.journey.place==='mountain'?'Hegyen':'Erdőben',`${S.journey.step}/${S.route?.csp||10} állomás`]}[m.mission_type]||['Úton','']);}
function dutyStamp(x){const [word,sub,kind='']=dutyWord(x);return !word?'':`<div class="stamp ${kind}" title="${dutyText(x).replace(/<[^>]*>/g,'')}"><b>${word}</b><small>${sub}</small></div>`}
/** Miért éri meg vezetőt képezni? A számok a szerver szabályaiból jönnek. */
function leaderInfo(){const r=S.rules.trainings.leader;openModal(`<h3>Miért jó az alakulatvezető?</h3><ul class="rules-list"><li><b>Tanítja a társait:</b> ez az alapdolga. Az egész alakulata +${S.rules.leaderXp}% tapasztalatot kap mindenért.</li><li><b>Utasítást ad:</b> az adatlapján te választod ki, mire figyeljen: ${Object.values(S.rules.leaderOrders).map(o=>o.name.toLowerCase()).join(', ')}.</li><li><b>Erősebb szakasz:</b> csatában mindenki támadása nő: 5% + a vezető minden intelligenciapontja után 0,5%, legfeljebb 25%.</li><li><b>Kitartóbb sor:</b> vezető nélkül a szakasz felének elestével vesztettek, vezetővel csak kétharmadnál.</li><li><b>Harcmodorokat tanul:</b> a Gyakorlótéren begyakorolhatja a Pajzsfalat, a Nyílzáport, a Rohamot és a Lovasrohamot. A szakasza ezeket választhatja az ösvényeken.</li><li><b>Gyorsabban fejlődik:</b> a képzéskor minden attribútuma +2, szintlépéskor ${S.rules.leaderPoints} pontot kap 1 helyett.</li><li><b>Olcsóbban gyakorol:</b> minden gyakorlása 1 CSP-vel kevesebbe kerül.</li></ul><p class="sub"><b>Tiszt is lehet belőle:</b> a Tisztikarba csak alakulatvezetőt nevezhetsz ki, külön betanítás után.</p><p class="sub">Képzés: Gyakorlótér › Kiképzés · ${r.csp} CSP, ${r.days} nap, legalább ${r.level}. szintű katona, 4. szintű Gyakorlótér. Minden alakulatnak egy vezetője lehet, a Helyőrségnek is. Őt a neve feletti ★ és a vörös-arany keret jelzi. Érdemes a legokosabb katonát választani.</p><div class="btnrow"><button class="primary" onclick="schoolGo('leader')">Alakulatvezetők</button><button onclick="closeModal()">Bezárás</button></div>`)}
/** A szakasz málhája csak összesít: minden holmi valamelyik katonánál van. */
const squadLoad=men=>`${men.reduce((a,s)=>a+s.load,0)}/${men.length*S.rules.carryMax} holmi`;
function packBox(n){
 const men=S.soldiers.filter(s=>+s.squad===n),n3=men.reduce((a,s)=>a+s.load,0),max=men.length*S.rules.carryMax,extra=backpackExtra(men),list=Object.keys(S.rules.packItems).map(slug=>[itemBySlug(slug),men.filter(s=>carries(s.id,slug)).map(s=>[s,carries(s.id,slug)])]).filter(([,who])=>who.length);
 return `<div class="pack"><div class="loadline" style="margin:0"><b>A szakasz málhája</b>${bar(max?n3/max*100:0)}<b>${n3}/${max} holmi</b></div><div class="pack-row">${list.map(([i,who])=>`<div class="pack-item"><img src="${asset(i.image)}" alt=""><span>${esc(i.name)}: <b>${who.reduce((a,[,q])=>a+q,0)}</b><small>${who.map(([s,q])=>esc(s.name)+(q>1?` (${q})`:'')).join(', ')}</small></span></div>`).join('')||'<small>Nincs náluk kötél, hátizsák vagy más holmi.</small>'}</div><small>${extra?`<b class="good">Hátizsákok: +${extra} tárgy</b> minden leletből, favágásból és felderítésből${extra>=S.rules.backpack.extra*S.rules.backpack.max?' (ennél több nem lehet)':''}. `:''}Egy katonánál legfeljebb ${S.rules.carryMax} holmi lehet, a fegyvere és a vértje is ebbe számít.</small></div>`
}
/** Kik szolgáltak egy cohors equitatában? */
function unitInfo(){const R=S.rules,lv=k=>+S.buildings.find(b=>b.building_key===k).level,where={stable:'istálló',training:'Gyakorlótér'};openModal(`<h3>Római csapatnemek</h3><p class="sub">A csapatod cohors equitata: gyalogosokból és lovasokból álló segédcsapat, amelyhez néha egy légió katonái is csatlakoztak.</p>${Object.values(R.units).map(u=>`<div class="relic"><img class="unit-pic" src="${asset(`unit_${u.name.toLowerCase()}.webp`)}" alt=""><div><b>${u.icon} ${u.name}</b><p class="sub">${u.text}</p><small>${u.effect}${u.need?` · <span class="${lv(u.need[0])>=u.need[1]?'good':'bad'}">${u.need[1]}. szintű ${where[u.need[0]]}${u.lead?` és ${u.lead}. szintű parancsnok`:''} kell hozzá</span>`:''}</small></div></div>`).join('')}<p class="sub">A pedes, és a 3. szintű istállótól a sagittarius is kaphat saját lovat: +${R.mounted.dexterity} ügyességet és +${R.mounted.constitution} alkatot ad neki, de ettől még nem lesz eques.</p><div class="btnrow"><button class="primary" onclick="closeModal();trainingTab='recruit';go('training')">Újoncképzés</button><button onclick="closeModal()">Bezárás</button></div>`)}
function barracks(){
 const wood=+itemBySlug('brushwood').qty,R=S.rules,wait=+(S.state.campfire_day??-1000)+R.campfireEvery-S.state.day_counter,burned=wait>0;
 openSquads=openSquads.filter(n=>S.squads.some(q=>+q.squad===n)).slice(0,2);
 if(!S.soldiers.some(s=>+s.id===pickedMan))pickedMan=0;const chosen=S.soldiers.find(s=>+s.id===pickedMan),movable=q=>chosen&&!chosen.busy&&+chosen.squad!==+q.squad&&!+q.road_count&&!leaderClash(chosen,q);
 const man=(s,q)=>{const [word]=s.busy?dutyWord(s):[''],lead=+q.leader_id===+s.id;return `<button class="man ${s.combat_role} ${s.busy?'busy':''} ${lead?'lead':''} ${+s.id===pickedMan?'sel':''}" draggable="${!s.busy}" ondragstart="event.dataTransfer.setData('text/plain','${s.id}')" onclick="pickMan(${s.id})" aria-pressed="${+s.id===pickedMan}" title="${esc(s.name)} · ${esc(s.unit)} · ${s.load}/${S.rules.carryMax} holmi · ${s.level}. szint · harcérték ${s.power} · morál ${s.morale}">${bust(s)}<em>${s.power}</em><i aria-hidden="true">${lead?'★':unitIcon(s)}</i>${word?`<u>${word}</u>`:''}${+s.unspent_points?'<s title="Elosztható pontja van">+</s>':''}<b>${esc(s.name)}</b></button>`};
 const tile=q=>{const n=+q.squad,men=S.soldiers.filter(s=>+s.squad===n).sort((a,b)=>(+b.id===+q.leader_id)-(+a.id===+q.leader_id)||a.combat_role.localeCompare(b.combat_role)||b.power-a.power),open=openSquads.includes(n),leader=leaderOf(q),can=movable(q);
  const state=!n?men.length?['itthon marad, véd','ok']:['üres','']:+q.road_count?['úton','']:men.length?+q.available_count>=4?['bevethető','ok']:['4 bevethető fő kell','']:['üres',''],free=innerWidth<1300?1:Math.max(1,8-men.length);
  return `<article class="army-row ${n?'':'garrison'} ${can?'can':''}" ondragover="event.preventDefault();this.classList.add('drop')" ondragleave="this.classList.remove('drop')" ondrop="dropSoldier(event,${n})"><div class="army-name"><h3>${esc(q.name)}</h3><em>${squadPower(n)}</em> harcérték · ${men.length} fő<br>málha ${squadLoad(men)}<br><span class="pill ${state[1]}">${state[0]}</span>${leader?` ★ +${leaderBonus(leader)}%`:''}${n&&S.army.designs[n]&&shapeOf(S.army.designs[n])?`<br>▦ ${S.rules.army.shapes[shapeOf(S.army.designs[n])].name} ${Math.round(shapeMatch(S.army.designs[n],countRoles(men))*100)}%`:''}</div>
  <div class="army-men">${men.map(s=>man(s,q)).join('')}${Array.from({length:free},()=>can?`<button class="man free" onclick="doAct('move_soldier',{id:${pickedMan},squad:${n}})" aria-label="${esc(chosen.name)} áthelyezése ide: ${esc(q.name)}">+</button>`:'<span class="man free" aria-hidden="true"></span>').join('')}</div>
  <div class="army-act"><button class="small" onclick="toggleSquad(${n})">${open?'Bezárás':'Részletek'}</button><button class="small" onclick="editSquad(${n})">Átnevezés</button></div></article>`};
 const panel=n=>{const q=S.squads.find(q=>+q.squad===n),men=S.soldiers.filter(s=>+s.squad===n),other=openSquads.find(o=>o!==n);
  return `<section class="panel squad-open" ondragover="event.preventDefault();this.classList.add('drop')" ondragleave="this.classList.remove('drop')" ondrop="dropSoldier(event,${n})"><div class="squad-banner ${n?'':'garrison'}"><div><div class="eyebrow">MEGNYITOTT ${n?'SZAKASZ':'ÁLLOMÁNY'}</div><h2>${esc(q.name)}</h2><small>${men.length} katona · harcérték ${squadPower(n)}</small></div><button class="small" onclick="toggleSquad(${n})" aria-label="${esc(q.name)} bezárása">× Bezárás</button></div>${n?shut('design')?lockCard('design'):designBox(n):''}${packBox(n)}<div class="soldier-grid">${men.sort((a,b)=>(+b.id===+q.leader_id)-(+a.id===+q.leader_id)).map(x=>soldierCard(x,other)).join('')||`<p class="sub">Üres alakulat. ${other===undefined?'Nyiss meg mellé egy másikat, és tedd át a katonákat.':'Tegyél át ide katonákat a másik alakulatból.'}</p>`}</div></section>`};
 view('Laktanya',`<div class="panel"><div class="title-row"><div><h2>Alakulatok <button class="small" onclick="statInfo()">Mit erősítenek az attribútumok?</button></h2><p class="sub">Kattints egy katonára az adataiért. Áthelyezéshez húzd át egy másik sorba, vagy kattints ott egy zöld helyre. A Helyőrség bárhány emberből állhat: ők nem indulnak útnak, hanem a betörések ellen védik a palánkot.</p></div><div class="count-badge">${S.soldiers.length}/${S.state.soldier_capacity}<small>férőhely</small></div></div>${payBar()}${heirloomBox()}
 <div class="army">${[...S.squads].sort((a,b)=>(+a.squad===0)-(+b.squad===0)||a.squad-b.squad).map(tile).join('')}</div><div class="army-foot">${[...Object.values(R.units).map(u=>[u.icon,u.name.toLowerCase()]),['★','alakulatvezető']].map(([i,n])=>`<span>${i} ${n}</span>`).join('')}<span>A szám a harcérték.</span><button class="small" onclick="unitInfo()">Római csapatnemek</button>${S.squads.length<R.squadsMax?'<button class="small" onclick="newSquad()">+ Új szakasz alapítása</button>':''}</div>${chosen?`<div class="army-pick"><div class="title-row"><div class="eyebrow">KIJELÖLT KATONA · ${esc(squadName(chosen.squad))}</div><button class="small" onclick="pickMan(0)">× Bezárás</button></div>${soldierCard(chosen)}</div>`:''}
 <div class="btnrow"><button onclick="doAct('campfire')" ${burned||wood<R.campfireBrushwood?'disabled':''}>Tábortűz · ${R.campfireBrushwood} rőzse</button><span class="sub" style="align-self:center">${burned?`A következő tábortűz ${wait} nap múlva jöhet.`:`+${R.campfireMorale} morál minden itthon lévőnek, hetente egyszer. Rőzse: ${wood} db.`}</span></div><div class="btnrow"><button class="small" onclick="fateInfo()">Katonasorsok: kor, jellem, kitüntetés</button><button class="small" onclick="veteranList()">Veteránok (${S.veterans.length})</button></div></div>
 ${openSquads.length?`<div class="squad-pair ${openSquads.length===2?'two':''}">${openSquads.map(panel).join('')}</div>`:''}${back()}`)
}
/** Két vezető nem szolgálhat egy alakulatban; a szerver is elutasítja. */
const leaderClash=(s,q)=>+s.leader&&(+q.leader_id||S.trainings.some(t=>t.kind==='leader'&&S.soldiers.some(x=>+x.id===+t.soldier_id&&+x.squad===+q.squad)));
/** A seregtábla: kijelölt katona és a kis arcképe. */
let pickedMan=0;
function pickMan(id){pickedMan=pickedMan===id?0:id;barracks();if(pickedMan&&innerWidth<=760)$('.army-pick')?.scrollIntoView({block:'nearest',behavior:'smooth'})}
/** Melyik kép illik a katonához? A gyalogos alakulatvezető tarajos sisakot kap. Képek: assets/face_*.webp (arckép) és unit_*.webp (egész alak). */
const unitPic=s=>s.combat_role==='melee'&&s.class!=='Eques'&&S.squads.some(q=>+q.leader_id===+s.id)?'centurio':s.class.toLowerCase();
const bust=s=>`<img class="bust" src="${asset(`face_${unitPic(s)}.webp`)}" alt="" draggable="false">`;
/** Harmadik megnyitásakor a legrégebben nyitott záródik be. */
function toggleSquad(n){const was=openSquads.includes(n);openSquads=was?openSquads.filter(o=>o!==n):[...openSquads,n].slice(-2);barracks();if(was)return;
 // Megnyitáskor a katonák fölött marad egy görgetésnyi hely, hogy az alakulatok kártyái is látszódjanak.
 const pair=$('.squad-pair');if(pair)scrollTo({top:Math.max(0,pair.getBoundingClientRect().top+scrollY-$('header').offsetHeight-190),behavior:'smooth'})}
function dropSoldier(ev,squad){ev.preventDefault();const id=ev.dataTransfer.getData('text/plain');ev.currentTarget.classList.remove('drop');if(id&&+S.soldiers.find(s=>+s.id===+id)?.squad!==squad)doAct('move_soldier',{id,squad})}
/** Mire jó az erő, az ügyesség, az alkat, az intelligencia és a védelem? A számok a szerver képletei (game-battle.php). */
function statInfo(){
 const row=(k,n,melee,ranged,both,cost)=>`<tr><th>${ic(k)} ${n}</th><td>${melee}</td><td>${ranged}</td><td>${both}</td><td>${cost}</td></tr>`;
 openModal(`<div class="sheet-cols" hidden></div><h2>Mit erősítenek az attribútumok?</h2><p class="sub">Minden szám egyetlen pontra értendő.</p><div class="table-wrap"><table class="deeds stat-table"><thead><tr><th></th><th>Közelharcos<small>pedes, legionarius, eques</small></th><th>Lövész<small>funditor, sagittarius</small></th><th>Mindenkinél</th><th>Amire figyelj</th></tr></thead><tbody>
 ${row('strength','Erő','<b class="good">+1 támadás</b>','+0,1 támadás','–','Lövésznél alig számít.')}
 ${row('dexterity','Ügyesség','+0,1 támadás','<b class="good">+1 támadás</b>','+2% találat a célpontnál lassabbakra, −2% az ellene jövő csapások esélye, és előbb támad','Közelharcosnál a sebzést alig növeli.')}
 ${row('constitution','Alkat','<b class="good">+2 életerő, +0,3 védelem</b>','+2 életerő, +0,3 védelem','Aki tovább áll, többet is üt','A támadást nem növeli.')}
 ${row('intelligence','Intelligencia','+0,2 támadás','+0,2 támadás','2 pontonként +1% kritikus találat (30%-ig). Vezetőnél: +0,5% támadás az egész alakulatnak, és 3 pontonként +1 vezetői erő','Sima katonánál lassabban térül meg.')}
 ${row('defense','Védelem','minden 2 pont 1-gyel csökkenti a kapott sebzést','ugyanígy','Felszerelésből és alkatból jön, pontot nem lehet rá tenni',`Pajzzsal a lövések ellen még +${S.rules.shieldGuard}.`)}
 </tbody></table></div><p><b>Gyengít is valamit?</b> Maga az attribútum nem ront el mást, de van ára: 10 pontonként eggyel drágább a gyakorlása, és amit az egyikre költesz, az a többitől hiányzik. A felszerelés viszont gyengíthet: a mínuszos értéke a kártyán pirosan látszik.</p><p class="sub">A kritikus találat másfélszer akkorát sebez. A nagyobb szint +2 életerőt is ad, a „szívós” jellem +8-at.</p><div class="btnrow"><button class="primary" onclick="closeModal()">Értem</button></div>`)}
/** A felszerelésből jövő rész az attribútum mellett. A fegyver gyorsasága az ügyességhez adódik, ahogy a csatában is. */
const gearMark=g=>g?` <em class="${g<0?'bad':''}">(${signed(g)})</em>`:'';
function soldierCard(x,other){
 const gear=S.gear.filter(g=>+g.soldier_id===+x.id),need=x.level*S.rules.soldierXpStep,m=+x.morale,points=+x.unspent_points,busy=x.busy,right=openSquads.indexOf(+x.squad)===0,leads=S.squads.some(q=>+q.leader_id===+x.id),tags=(leads?'<span class="pill lead">★ Alakulatvezető</span>':Object.values(S.officers).some(id=>+id===+x.id)?`<span class="pill lead">Tiszt: ${S.rules.officers[Object.entries(S.officers).find(([,id])=>+id===+x.id)[0]].name}</span>`:+x.leader?`<span class="pill">Kiképzett vezető</span>${!busy&&!+S.squads.find(q=>+q.squad===+x.squad)?.leader_id?` <button class="small" onclick="doAct('appoint_leader',{id:${x.id}})">Kinevezés</button>`:' <small>Tedd olyan alakulatba, ahol nincs vezető.</small>'}`:'')+(S.doctors.includes(+x.id)?'<span class="pill">Orvos</span>':'')+(S.grooms.includes(+x.id)?'<span class="pill">Lovász</span>':'')+(S.scholars.includes(+x.id)?'<span class="pill">Tudós</span>':'');
 return `<div class="soldier ${busy?'away':''} ${leads?'leads':''}" draggable="${!busy}" ondragstart="event.dataTransfer.setData('text/plain','${x.id}')"><div class="soldier-top"><span class="face">${bust(x)}</span><div class="who"><b>${esc(x.name)}</b><br><small>${x.age} éves${+x.age>=S.rules.retireAge?' · leszerel, amint itthon van':+x.age>=S.rules.retireAge-3?` · <span class="bad">${S.rules.retireAge-x.age} éve van hátra</span>`:''} · ${esc(x.unit)}</small><div class="vitals"><span title="Életerő: 20 + az alkat kétszerese + a szint kétszerese + a csapatnem és a jellem ráadása">♥ <b>${x.hp}</b> életerő</span><span title="A másfélszeres sebzésű találat esélye: az intelligencia és a fegyver növeli">✸ <b>${dec(x.crit)}%</b> kritikus</span>${x.block?`<span title="Ekkora eséllyel véd ki egy csapást teljesen">⛨ <b>${dec(x.block)}%</b> blokkolás</span>`:''}</div></div>${busy?dutyStamp(x):''}<div class="power">${x.power}<small>harcérték</small></div></div>${tags?`<div>${tags}</div>`:''}${leads?leaderBox(x):''}${fateLine(x)}
 ${points?`<div class="level-line"><button class="linkish" onclick="statInfo()">Melyik pont mit erősít?</button></div>`:''}<div class="level-line"><span>${x.level}. szint</span>${bar(x.experience/need*100)}<span>${x.experience}/${need} XP</span></div>
 <div class="statline">${Object.entries(STATS).map(([k,n])=>{const h=horseGives(x,k),g=({strength:x.gear.strength,dexterity:x.gear.speed}[k]||0)+h;return `<span ${g?`title="Alap: ${x[k]}, felszerelés${h?' és ló':''}: ${g>0?'+':''}${g}"`:''}>${ic(k)}${n}<b>${dec(+x[k]+g)}${gearMark(g)}</b>${points?`<button class="plus" onclick="doAct('allocate_soldier_point',{id:${x.id},stat:'${k}'})" aria-label="${n} növelése">+</button>`:''}</span>`}).join('')}<span title="Alkatból ${Math.round(x.constitution*.3)}, felszerelésből ${x.gear.defense}">${ic('defense')}Védelem<b>${dec(Math.round(x.constitution*.3)+x.gear.defense)}${gearMark(x.gear.defense)}</b></span></div>${points?`<small class="good">${points} elosztható pont</small>`:''}
 <div class="morale-row"><span>Morál</span><div class="morale-track"><i style="width:${m}%;background:${m<35?'#c8644e':m<60?'#c5a35c':'#7fa866'}"></i></div><b>${m}</b></div>
 <div class="loadline" title="Fegyver, vért, cipő és málha együtt; a sisak és a pajzs nem számít bele"><span>Holmi</span>${bar(x.load/S.rules.carryMax*100)}<b>${x.load}/${S.rules.carryMax}</b></div>${x.horse?`<div class="mount">${horsePic(x.horse)}<div><b>${esc(x.horse.name)}</b>, a saját lova · ${x.horse.condition}%${x.horse.fit?`<br><small class="good">+${S.rules.mounted.dexterity} ügyesség, +${S.rules.mounted.constitution} alkat</small>`:' · <b class="bad">kimerült, most gyalog harcol</b>'}</div></div>`:''}
 <div class="gearline">${gear.map(g=>`<span class="slot"><img src="${asset(g.image)}" alt="">${esc(g.name)}${+g.qty>1?` <em>×${g.qty}</em>`:''}${busy?'':`<button onclick="doAct('remove_gear',{gear_id:${g.id}})" title="Vissza a raktárba" aria-label="${esc(g.name)} levétele">×</button>`}</span>`).join('')}${busy?'':`<button class="small" onclick="openGear(${x.id})">+ Felszerelés</button>${!x.horse&&S.rules.riders[x.class]&&!shut('stable')?`<button class="small" onclick="openMount(${x.id})">♞ Saját ló</button>`:''}${other!==undefined?`<button class="small primary move" onclick="doAct('move_soldier',{id:${x.id},squad:${other}})">${right?`${esc(squadName(other))} →`:`← ${esc(squadName(other))}`}</button>`:`<button class="small" onclick="openMove(${x.id})">Áthelyezés</button>`}`}</div></div>`
}
/** A vezető lapja: mit ad most az alakulatának, és mire figyeljen. */
function leaderBox(x){
 const q=S.squads.find(q=>+q.leader_id===+x.id),R=S.rules,o=orderOf(x),men=S.soldiers.filter(s=>+s.squad===+q.squad).length;
 return `<details class="lead-box" open><summary>${esc(q.name)} vezetése</summary><ul><li><b>+${R.leaderXp+o.xp}% XP</b> mind a ${men} katonának</li><li><b>+${leaderBonus(x)}% támadás</b> minden csatában</li><li><b>Kitartóbb sor:</b> csak a kétharmad elestével bomlik fel</li><li><b>Harcmodorai:</b> ${['Arcvonal',...Object.entries(S.styles[x.id]||{}).map(([k,n])=>`${R.styles[k].title} ${ROMAN[n]}`)].join(', ')} · <button class="linkish" style="color:#ffe08a" onclick="styleLeader=${x.id};trainingTab='styles';closeModal();go('training')">Gyakorlótér</button></li>${o.wound?`<li><b>${String(o.wound).replace('-','−')}%</b> esély a kórházra, ha valaki elesik</li>`:''}</ul><div class="orders" role="group" aria-label="Utasítás">${Object.entries(R.leaderOrders).map(([k,v])=>`<button class="small ${v===o?'on':''}" aria-pressed="${v===o}" title="${esc(v.text)}" onclick="doAct('leader_order',{squad:${q.squad},order:'${k}'})" ${x.busy?'disabled':''}>${v.name}</button>`).join('')}</div><small>${esc(o.text)}</small></details>`
}
/** Jellem, bajtárs, kitüntetés, maradandó seb. */
/** Névvel őrzött fegyver, vagy hogy mennyi hiányzik még a névhez. */
function weaponPill(x){
 const base=S.mainWeapons[x.id],N=S.rules.named;if(!base)return '';const own=S.namedWeapons.filter(w=>+w.soldier_id===+x.id),now=own.find(w=>w.base===base),wins=+(S.weaponWins.find(w=>+w.soldier_id===+x.id&&w.base===base)?.wins||0),tab=S.rules.smith.bases[base].tab.toLowerCase();
 return now?`<span class="pill named" title="Híres fegyver (${esc(tab)}): +${Math.round(N.attack*100)}% támadás.${now.past?` Korábban az övé volt: ${esc(now.past)}.`:''}">⚔ ${esc(now.name)}</span>`:own.length?`<span class="pill" title="Csak akkor segít, ha újra ilyet forgat: ${esc(S.rules.smith.bases[own[0].base].tab.toLowerCase())}">${esc(own[0].name)} pihen</span>`:wins?`<span class="pill" title="${N.wins} megnyert csata után a fegyvere nevet kap, és +${Math.round(N.attack*100)}% támadást ad">Fegyvere: ${wins}/${N.wins} győzelem</span>`:''
}
/** A leszerelt veteránok híres fegyverei új gazdára várnak. */
const heirlooms=()=>S.namedWeapons.filter(w=>w.soldier_id===null),weaponHeirs=w=>S.soldiers.filter(s=>S.mainWeapons[s.id]===w.base&&!s.busy&&!S.namedWeapons.some(n=>+n.soldier_id===+s.id&&n.base===w.base));
const heirloomBox=()=>heirlooms().length?`<div class="message tip"><b>Híres fegyverek új gazdára várnak</b>${heirlooms().map(w=>`<p><b>${esc(w.name)}</b> (${esc(S.rules.smith.bases[w.base].tab.toLowerCase())}), előtte az övé volt: ${esc(w.past)}. <button class="small" onclick="pickHeir(${w.id})">Ki örökölje?</button></p>`).join('')}</div>`:'';
function pickHeir(id){
 const w=S.namedWeapons.find(x=>+x.id===id),men=weaponHeirs(w).sort((a,b)=>b.power-a.power);
 openModal(`<h3>Ki örökölje: ${esc(w.name)}?</h3><p class="sub">Előtte az övé volt: ${esc(w.past)}. Csak az kaphatja meg, aki itthon van, és ugyanilyen fegyvert hord (${esc(S.rules.smith.bases[w.base].tab.toLowerCase())}). +${Math.round(S.rules.named.attack*100)}% támadást és +5 morált ad.</p>${men.map(s=>`<button class="choice" onclick="closeModal();doAct('weapon_inherit',{weapon:${w.id},soldier_id:${s.id}})">${bust(s)}<span>${esc(s.name)}<small>${esc(s.unit)} · ${s.level}. szint</small></span><b>${s.power}</b></button>`).join('')||'<p class="notice">Most senki sincs itthon, aki ilyen fegyvert hord. Adj valakinek egyet a laktanyában, és gyere vissza.</p>'}<div class="btnrow"><button onclick="closeModal()">Mégse</button></div>`)
}
function fateLine(x){
 const R=S.rules,t=R.traits[x.trait],friend=S.soldiers.find(s=>+s.id===+x.friend_id),medals=x.medals.split(',').filter(Boolean),scar=R.scars[x.scar];
 return `<div class="fate">${t?`<span class="pill" title="${esc(t[1])}">${t[0]}</span>`:''}${friend?`<span class="pill" title="Egymás mellett harcolva +${Math.round(R.friendAttack*100)}% támadás">Bajtársa: ${esc(friend.name)}</span>`:''}${medals.map(m=>`<span class="pill medal" title="${esc(R.medals[m][1])}: +${Math.round(R.medalAttack*100)}% támadás">${esc(R.medals[m][0].split(' (')[0])}</span>`).join('')}${weaponPill(x)}${scar?`<span class="pill hurt" title="Maradandó seb: ${STATS[scar[1]]} −${scar[2]}">${esc(scar[0])}</span>`:''}</div>`
}
function fateInfo(){const R=S.rules;openModal(`<h3>Katonasorsok</h3><ul class="rules-list"><li><b>Kor:</b> az újoncok ${R.recruitAge[0]}–${R.recruitAge[1]} évesen érkeznek, minden zsoldnapon egy évet öregszenek. ${R.retireAge} évesen leszerelnek, földet és polgárjogot kapnak.</li><li><b>Utánpótlás:</b> a leszerelő katona felszerelése a raktárba, a saját lova az istállóba kerül. A helyére a Gyakorlótéren képezhetsz újoncot.</li><li><b>Veteránok:</b> minden ${R.veteransPerCrate} letelepedett veterán hetente egy láda ellátmányt küld.</li><li><b>Bajtársak:</b> győztes csata után barátság szövődhet két katona között. Egymás mellett harcolva +${Math.round(R.friendAttack*100)}% a támadásuk.</li><li><b>Maradandó seb:</b> súlyos sebesülés után néha megmarad a nyoma.</li></ul><h4>Jellemvonások</h4><ul class="rules-list">${Object.values(R.traits).map(([n,e])=>`<li><b>${n}:</b> ${e}</li>`).join('')}</ul><h4>Kitüntetések</h4><p class="sub">Mindegyik +${Math.round(R.medalAttack*100)}% támadás és egyszeri morál.</p><ul class="rules-list">${Object.values(R.medals).map(([n,e])=>`<li><b>${n}:</b> ${e}</li>`).join('')}</ul><div class="btnrow"><button onclick="closeModal()">Értem</button></div>`)}
function veteranList(){openModal(`<h3>Letelepedett veteránok</h3>${S.veterans.length?`<table class="deeds"><thead><tr><th>Név</th><th>Csapatnem</th><th>Szint</th><th>Legyőzött</th><th>Kitüntetés</th></tr></thead><tbody>${S.veterans.map(v=>`<tr><td>${esc(v.name)}</td><td>${esc(v.class)}</td><td>${v.level}</td><td>${v.kills||'–'}</td><td>${v.medals.split(',').filter(Boolean).length||'–'}</td></tr>`).join('')}</tbody></table>`:'<p class="sub">Még senki sem szerelt le.</p>'}<div class="btnrow"><button onclick="closeModal()">Bezárás</button></div>`)}
/** Egy tárgy alapja: a színes és +1…+5 változatok mind ugyanahhoz az alaptárgyhoz tartoznak. */
const gearBase=slug=>itemBySlug(slug).base||slug,isGraded=slug=>slug in S.rules.smith.bases,gearSum=i=>+i.bonus.strength+ +i.bonus.defense+ +i.bonus.speed;
/** Felszerelés és málha egy katonának. Az ablak nyitva marad, hogy több holmit is rá lehessen adni. A pick egy alaptárgy: ilyenkor a fokozatai közül lehet választani. */
function openGear(id,pick=''){
 const s=S.soldiers.find(x=>+x.id===id),R=S.rules,own=S.gear.filter(g=>+g.soldier_id===id),worn=own.filter(g=>!(g.slug in R.packItems)),types=worn.map(g=>S.items.find(i=>+i.id===+g.item_id).bonus.type),melee=s.combat_role==='melee',pugio=melee&&+S.buildings.find(b=>b.building_key==='barracks').level>=3,isDagger=x=>gearBase(x.slug)==='dagger',dagger=worn.some(isDagger);
 const fits=i=>pugio&&isDagger(i)?!dagger:!types.some((t,k)=>t===i.bonus.type&&!(pugio&&isDagger(worn[k])))&&(i.category!=='weapon'||melee||R.anyRoleWeapons.includes(i.base))&&(i.category!=='shield'||melee)&&(i.category!=='bow'||s.class===R.bowClass);
 const all=S.items.filter(i=>+i.qty>0&&i.wearable),wear=all.filter(i=>!(i.slug in R.packItems)&&fits(i)),load=all.filter(i=>i.slug in R.packItems);
 const line=i=>{const room=loadRoom(s,i.slug),has=carries(id,i.slug),single=has&&R.loadSingle.includes(i.slug),note=[bonusText(i.bonus),R.perks[i.slug]].filter(Boolean).join(' · ');return `<button class="choice" onclick="doAct('assign_gear',{soldier_id:${id},item_id:${i.id}},()=>openGear(${id}))" ${room?'':'disabled'}><img src="${asset(i.image)}" alt=""><span>${esc(i.name)}${has?` · nála ${has}`:''}<small>${note}${room?'':`${note?' · ':''}<b class="bad">${single?'egy elég':'nincs több helye'}</b>`}</small></span><b>${i.qty} db</b></button>`};
 const grades=base=>wear.filter(i=>gearBase(i.slug)===base).sort((a,b)=>gearSum(b)-gearSum(a));
 if(pick&&grades(pick).length)return openModal(`<h3>${esc(itemBySlug(pick).name)} · melyiket kapja?</h3><p class="sub">${esc(s.name)} ezek közül választhat a raktárból. A legerősebb van legfelül.</p>${grades(pick).map(line).join('')}<div class="btnrow"><button onclick="openGear(${id})">← Vissza</button></div>`);
 // A több fokozatú tárgyakból csak egy sor látszik, az összes darabbal együtt.
 const wearLines=[...new Set(wear.map(i=>gearBase(i.slug)))].map(base=>{if(!isGraded(base))return line(itemBySlug(base));const g=grades(base),i=itemBySlug(base);return `<button class="choice" onclick="openGear(${id},'${base}')"><img src="${asset(i.image)}" alt=""><span>${esc(i.name)}<small>${g.length>1?`${g.length} változat közül választhatsz`:'Megnézem és felszerelem'}</small></span><b>elérhető ${g.reduce((n,x)=>n+ +x.qty,0)} db ›</b></button>`}).join('');
 openModal(`<h3>${esc(s.name)} · felszerelés</h3><p class="sub">Összesen ${R.carryMax} holmi lehet nála, a fegyverével és a vértjével együtt. A sisak, a pajzs és az íj nem számít bele.</p><div class="loadline"><span>Holmi</span>${bar(s.load/R.carryMax*100)}<b>${s.load}/${R.carryMax}</b></div>${own.length?`<div class="gearline">${own.map(g=>`<span class="slot"><img src="${asset(g.image)}" alt="">${esc(g.name)}${+g.qty>1?` <em>×${g.qty}</em>`:''}<button aria-label="${esc(g.name)} vissza a raktárba" title="Vissza a raktárba" onclick="doAct('remove_gear',{gear_id:${g.id}},()=>openGear(${id}))">×</button></span>`).join('')}</div>`:''}<h4 style="margin-top:12px">Fegyver${s.class===R.bowClass?', íj':''}, vért, cipő, sisak${melee?', pajzs':''}</h4>${wearLines||'<p class="sub">Nincs neki való szabad felszerelés a raktárban.</p>'}<h4 style="margin-top:12px">Málha</h4>${load.map(line).join('')||'<p class="sub">Nincs a raktárban kötél, hátizsák, rőzse, kerék vagy szekér.</p>'}<div class="btnrow"><button class="primary" onclick="closeModal()">Kész</button></div>`)
}function openMove(id){const s=S.soldiers.find(x=>+x.id===id);openModal(`<h3>${esc(s.name)} áthelyezése</h3><p class="sub">Induláshoz egy szakaszban legalább négy bevethető katona kell.</p>${S.squads.filter(q=>+q.squad!==+s.squad).map(q=>`<button class="choice" ${leaderClash(s,q)?'disabled':''} onclick="closeModal();doAct('move_soldier',{id:${id},squad:${q.squad}})"><span>${esc(q.name)}${leaderClash(s,q)?'<small>már van vezetője</small>':''}</span><b>${q.soldier_count} fő</b></button>`).join('')}<div class="btnrow"><button onclick="closeModal()">Mégse</button></div>`)}
const nameForm=(title,value,send)=>openModal(`<h3>${title}</h3><form novalidate onsubmit="event.preventDefault();const name=$('#newSquadName').value.trim();if(!name)return toast('Adj nevet az alakulatnak.',true);closeModal();${send}"><label class="field">Név<input id="newSquadName" maxlength="32" value="${esc(value)}"></label><div class="btnrow"><button class="primary">Mentés</button><button type="button" onclick="closeModal()">Mégse</button></div></form>`);
function editSquad(n){nameForm('Alakulat átnevezése',squadName(n),`doAct('rename_squad',{squad:${n},name})`)}
function newSquad(){nameForm('Új szakasz alapítása',['','Első','Második','Harmadik','Negyedik','Ötödik','Hatodik','Hetedik','Nyolcadik'][S.squads.length]+' szakasz',`doAct('create_squad',{name})`)}

// [ZSOLD] A heti zsold minden katonának jár, bárhol van. Ez a sáv mutatja, mikor és mennyi esedékes.
function payBar(){
 const n=S.soldiers.length,wage=S.wage,food=+S.state.supply_need,have=+itemBySlug('supplies').qty,gold=+S.state.gold,left=Math.max(0,(stamp(S.state.next_payday_at)-simNow())/864e5);
 const fire=+S.state.fire_need,wood=+itemBySlug('brushwood').qty,missing=[gold<wage?moneyText(wage-gold):'',have<food?`${food-have} láda ellátmány`:'',wood<fire?`${fire-wood} rőzse`:''].filter(Boolean),short=missing.length>0;
 return `<div class="paybar ${short?'short':''}"><div><b>Heti zsold: ${COIN} ${money(wage)} és ${food} ${ic('supply')}${fire?` + ${fire} rőzse`:''}</b><small>${n} katona: fejenként ${S.rules.wage} ezüst${wage<n*S.rules.wage?', a pontos számadás miatt 10%-kal kevesebb':''}, minden ${S.rules.perSupply} fő után 1 láda ellátmány${food>Math.ceil(n/S.rules.perSupply)?', télen másfélszer ennyi':''}${fire?`, és a téli tüzekhez ${S.rules.winterFire.each} főre 1 rőzse`:''}, ${S.rules.paydayEvery} naponta.</small></div><div class="payday"><small>Esedékes</small><b>${timer(S.state.next_payday_at)} múlva</b>${bar(100-left/S.rules.paydayEvery*100,short)}</div><small class="${short?'bad':'good'}">${short?`Még hiányzik: ${missing.join(', ')}. Hiány esetén csökken a morál.`:`Mindenből van elég. Teljes kifizetéskor +${S.rules.paydayMorale} morál jár.`}${have<food?` <button class="linkish" onclick="go('map2')">Ellátmányért küldj embert a szomszédos mezőkre</button>`:''}</small></div>`
}

// [KERESKEDŐ] Az ismert városok és a helyőrség között jár. A híreit egy gombnyomásra mondja el.
const merchantHere=()=>S.merchant.status==='here';
const merchantNews=()=>merchantHere()&&!+S.merchant.news_told;
function merchantBox(){
 const m=S.merchant,from=m.city?` (${esc(m.city)})`:'';
 return `<div class="merchant ${merchantHere()?'here':''}"><div class="portrait-medallion small">${esc(m.name.slice(0,2))}</div><div class="merchant-text"><b>${esc(m.name)}, a kereskedő</b>${merchantHere()?`<small>Itt van${from}, még ${timer(m.change_at)}. Olcsóbban ad, többért vesz, és ellátmányt is árul.</small>`:`<small>Úton van${from}. Visszatér: ${timer(m.change_at)} múlva. Új híreket csak akkor hallotok, amikor itt van.</small>`}</div>${merchantHere()?merchantNews()?`<button class="claim" onclick="hearMerchant()">Mi hír a világban?</button>`:'<span class="pill">Minden hírét elmondta</span>':''}</div>`
}
const NEWS_KINDS={plan:'TERVRAJZ',event:'A BIRODALOM ESEMÉNYE',festival:'ÜNNEP',daily:'APRÓSÁG',tip:'JÓ TANÁCS',chatter:'SZÓBESZÉD',found:'FELFEDEZÉS'};
const newsCard=n=>`<article class="${n.kind}"><div class="eyebrow">${NEWS_KINDS[n.kind]||'HÍR'}</div><h3>${esc(n.title)}</h3><p>${esc(n.text)}</p>${n.q!=null?`<button class="small" onclick="closeModal();showHex(${n.q},${n.r})">Mutasd a térképen</button>`:''}</article>`;
async function hearMerchant(){const r=await doAct('merchant_news');if(r?.news)openModal(`<div class="eyebrow">${esc(S.merchant.name.toUpperCase())} HÍREI</div><h2>Ezt hallotta útközben</h2><div class="news one">${r.news.map(newsCard).join('')}</div><div class="btnrow"><button class="primary" onclick="closeModal()">Köszönjük</button></div>`)}

// [BETÖRÉSEK] Közelgő támadás, harcmodor, palánk, csatajelentés.
const raidNew=()=>S.raid.last?.report&&+S.raid.last.id>+(S.state.raid_seen||0);
/** A barbár csapat képekkel, fajtánként összeszámolva. mode: '' = értékekkel, 'small' = csak a darabszám, 'after' = csata után, az elesettekkel. */
const warband=(list,mode='')=>list?.length?`<div class="warband ${mode&&'small'}">${list.map(f=>`<div class="foeman ${f.chief?'chief':''} ${mode==='after'&&f.down===f.count?'gone':''}" title="${esc(f.text)}"><img src="${asset(f.image)}" alt="" loading="lazy"><b>${f.count>1?f.count+' × ':''}${esc(f.name)}</b>${mode==='after'?`<small>${f.down?f.count>1?`${f.down} elesett`:'elesett':'megmenekült'}</small>`:mode?'':`<small>${f.hp} életerő · ${f.attack} támadás</small><small title="Védelem közelharc és lövés ellen">⚔ ${dec(f.defense)} · ➶ ${dec(f.guard)} védelem</small>${f.ranged?'<small class="bad">messziről támad</small>':''}`}</div>`).join('')}</div>`:'';
/** Kik az ellenfelek egy provincia környékén? Csak ott jelenik meg, ahol tudjuk. */
const peopleOf=name=>Object.values(S.rules.peoples).find(p=>p.near.some(n=>name.startsWith(n)));
const peopleLine=name=>{const p=peopleOf(name);return p?`<div class="people" title="${esc(p.text)}">${p.faces.slice(0,3).map(f=>`<img src="${asset(f)}" alt="" loading="lazy">`).join('')}<span>Környékbeli törzsek: <b>${p.name.toLowerCase()}</b></span></div>`:''};
/** Az első barbár: ekkor nyílik meg a palánk, és egy nap van felkészülni. */
function raidAlarm(){const c=S.raid.coming;openModal(`<div class="unlock"><img class="unit-pic alarm" src="${asset(c.foes[0].image)}" alt=""><div class="eyebrow">RIADÓ</div><h2>Barbár az erdő szélén!</h2><p>Az őrszemek egy magányos portyázót láttak. <b>${timer(c.arrive_at)}</b> múlva ér ide.</p><p>Most csak egy jön, de ha nem fogadja senki, többen követik. Két dolgod van:</p></div>
 <button class="choice" onclick="closeModal();go('defence')"><span><b>Építsd fel a palánkot</b><small>Új lehetőség: a mögüle harcolókat védi.</small></span><b>›</b></button><button class="choice" onclick="closeModal();go('barracks')"><span><b>Állíts embereket a Helyőrségbe</b><small>Az első támadót az őrségben lévők fogadják. Most ${S.raid.guards} katona van ott.</small></span><b>›</b></button><div class="btnrow"><button class="primary" onclick="closeModal()">Rendben</button></div>`)}
function palisadeCard(){
 if(shut('palisade')&&!S.mapAdmin)return lockCard('palisade');
 const gate=researchGate('palisade',+S.raid.palisade+1,'build:palisade');
 const P=S.rules.palisade,n=+S.raid.palisade,next=n+1,logs=+itemBySlug('log').qty,cost=P.log*next,started=paidFor('build:palisade')>0,pct=k=>Math.round(k*P.weaken*100);
 return `<div class="card palisade"><div class="eyebrow">${n?n+'. SZINT':'MÉG NEM ÉPÜLT MEG'}</div><h3>Palánk</h3><p class="sub">Betöréskor a palánkról harcoló katonák szintenként +${P.defense} védelmet kapnak, a támadók csapásai pedig ${pct(1)}%-kal gyengülnek.</p>${n?`<p>Most: <b class="good">+${n*P.defense} védelem, −${pct(n)}% támadás</b></p>`:''}${n>=P.max?'<p class="sub">A legmagasabb szinten van.</p>':gate?gateNote(gate):S.mapAdmin?`<p class="sub">Ár: <b class="good">ingyenes</b> (admin)</p>${stepButton('build:palisade',0,n?`Megerősítés ${next}. szintre`:'Palánk építése',"doAct('build_palisade')")}`:`<p class="sub">Ár: ${started?`a farönk már beépítve · még ${P.csp*next-paidFor('build:palisade')} CSP`:`<span class="${logs<cost?'bad':''}">${cost} farönk</span> · ${P.csp*next} CSP, egyesével is`}</p>${stepButton('build:palisade',P.csp*next,n?`Megerősítés ${next}. szintre`:'Palánk építése',"doAct('build_palisade')",!started&&logs<cost)}`}</div>`
}
/** Egy védmű vagy ostromgép kártyája; a palánkhoz hasonlóan CSP-nként építhető. */
function workCard(k){
 const w=S.rules.works[k],n=+S.raid.works[k],next=n+1,times=w.flat?1:next,job='build:work_'+k,started=paidFor(job)>0,free=S.mapAdmin,items=Object.entries(w.items).map(([s,q])=>[itemBySlug(s),q*times]),ok=items.every(([i,q])=>+i.qty>=q),[need,lv]=w.need,have=need==='palisade'?+S.raid.palisade:+S.raid.works[need],gate=researchGate(k,next,job),full=k==='ballista'?Math.min(w.max,4+ +S.raid.works.tower):w.max;
 return `<div class="card palisade">${w.image?`<div class="building-art"><img src="${asset(w.image)}" alt="" loading="lazy"></div>`:''}<div class="eyebrow">${n?w.flat?`${n} / ${full} ${k==='ballista'?'NYÍLVETŐ':'TORONY'} ÁLL`:`${n} / ${w.max}. SZINT`:'MÉG NEM ÉPÜLT MEG'}</div><h3>${w.name}</h3><p class="sub">${w.text}</p>${n&&w.steps?`<p>Most: <b class="good">${w.steps[n-1].toLowerCase()}</b></p>`:''}${n&&w.ranged?`<p>Most: <b class="good">+${Math.round(n*w.ranged*100)}% lövésztámadás</b></p>`:''}${n&&k==='ballista'?`<p>Most: <b class="good">−${Math.round(n*w.hp*100)}% életerő a támadóknak</b><br>Nyílvető van bent: <b>${n>=full?'mind a '+full+' toronyban':`${n} toronyban a ${full} közül`}</b></p>`:''}${k==='ballista'&&n>=full&&n<w.max?`<p class="sub">${padlock} Minden toronyban áll már egy. Ha új őrtorony épül, abba is kerülhet.</p>`:n>=w.max?`<p class="good">${k==='ballista'?'Minden toronyban áll nyílvető.':w.flat?'Mindegyik torony áll.':'A legmagasabb szinten van.'}</p>`:have<lv?`<p class="sub">${padlock} Előbb kell hozzá: <b>${need==='palisade'?'palánk':S.rules.works[need].name.toLowerCase()}, ${lv}${need==='tower'?' db':'. szint'}</b>.</p>`:gate?gateNote(gate):`<p class="sub">Ár: ${free?'<b class="good">ingyenes</b> (admin)':started?`az anyag már beépítve · még ${w.csp*times-paidFor(job)} CSP`:`${items.map(([i,q])=>`<span class="${+i.qty<q?'bad':''}">${q} ${esc(i.name.toLowerCase())}</span> · `).join('')}${w.csp*times} CSP, egyesével is`}${k==='ballista'?`<br>Ez a nyílvető <b>${ballistaAt(n)}</b> kerül.`:w.flat?`<br>Ez a torony <b>${CAMP_TOWERS[n][3]}</b> épül.`:''}</p>${stepButton(job,free?0:w.csp*times,w.flat?`${next}. ${k==='ballista'?'nyílvető':'torony'} építése`:w.steps?`${w.steps[n]} ásása`:n?`Fejlesztés ${next}. szintre`:'Megépítés',`doAct('build_work',{work:'${k}'})`,!free&&!started&&!ok)}`}</div>`
}
/** A Védelem oldal: parancs, betörés, segítség, eddigi harcok. A fejléc riadójelzése, a tábor kapuja és Palánk sora nyitja meg. */
const worksText=()=>Object.entries(S.rules.works).filter(([k,w])=>w.group==='defence'&&+S.raid.works[k]).map(([k,w])=>`${w.flat?`${S.raid.works[k]} ${w.one}`:w.steps?w.steps[S.raid.works[k]-1].toLowerCase():`${w.name.toLowerCase()} ${S.raid.works[k]}. szint`}`).join(', ');
function defence(){view('Védelem',`<div class="panel"><div class="raid-top"><button class="${raidNew()?'primary':''}" onclick="raidLog()">${glyph('scroll')} Eddigi támadások <b>${S.raid.count}</b></button></div>${defencePanel()}${back()}</div>`)}
function defencePanel(){

 const r=S.raid,c=r.coming,T=S.rules.tactics,away=S.soldiers.length-r.defenders,road=S.assignments.filter(a=>a.status!=='returning');
 const orders=Object.entries(T).map(([k,[name,text]])=>{const o=c?.odds[k],on=(c?c.tactic:r.order)===k;return `<button class="tactic ${on?'on':''}" aria-pressed="${on}" onclick="doAct('raid_tactic',{tactic:'${k}'})"><b>${on?'✓ ':''}${name}</b><small>${text}</small>${o?`<span class="odds">${bar(o.chance,o.chance<50)}<b class="${o.chance<50?'bad':'good'}">${o.chance}%</b></span><small>várhatóan ${String(o.down).replace('.',',')} katona esik el</small>`:''}</button>`}).join('');
 const camp=r.camp?`<div class="message tip"><b>A betörők tábora</b><p>${campText()}</p>${warband(r.camp.foes,'small')}<div class="btnrow"><button class="primary small" onclick="campGo()">Tábor a térképen</button></div></div>`:'';
 return `${camp}${c?`<div class="encounter"><div class="eyebrow">BARBÁR BETÖRÉS KÖZELEDIK</div><h2>${c.demo?'Egy magányos portyázó':`${esc(c.tribe)}: ${c.strength} harcos`}</h2><p>${c.demo?'Megérkezik':'Megérkeznek'}: <b>${timer(c.arrive_at)}</b> múlva. A csata magától lezajlik, akkor is, ha nem vagy itt.</p>
 <div class="versus"><div class="side"><h3>Védők</h3><p class="sub">${c.demo?r.guards?`<b class="good">${r.guards} katona</b> áll őrséget a Helyőrségben. ${r.guards<r.defenders?`Még ${r.defenders-r.guards} ember fut oda a szakaszokból.`:'Ők fogadják.'}`:`<b class="bad">A Helyőrségben nincs senki.</b> Így csak ${r.defenders} katona ér oda időben.`:`<b class="good">${r.defenders} katona</b> van itthon szabadon. A Helyőrségben ${r.guards} áll őrséget: nekik +${Math.round(S.rules.guard.attack*100)}% támadás és +${S.rules.guard.defense} védelem jár.`}${away&&!c.demo?`<br><b class="bad">${away} katona</b> távol, munkán, kiképzésen vagy kórházban.`:''}${c.allies.length?`<br>Szövetségesek: <b class="good">${esc(c.allies.join(', '))}</b>`:''}<br>Palánk: <b>${r.palisade}. szint</b>${worksText()?`, ${worksText()}`:''}<br>Beásás: <b>${dec(S.army.dig.average)}/${S.army.dig.max} nap</b></p></div><div class="vs">VS</div><div class="side"><h3>${esc(c.tribe)}</h3><p class="sub">${c.demo?'Egyetlen harcos, aki a határt kémleli. Erősebb, mint egy katonád, de többen elbírtok vele.':`${c.strength} harcos, a vezérük: ${esc(c.foes.find(f=>f.chief)?.name.toLowerCase()||'törzsfő')}. Az erejük a tiédhez mérhető.<br><b>${c.note}</b>`}</p></div></div>
 ${warband(c.foes)}
 <div class="tactics">${orders}</div>
 <p class="sub">Az esély a most itthon lévő katonákkal értendő. Ha többen hazaérnek, javul.</p>
 <div class="encounter-actions">${road.length?`<button onclick="go('campaign')">Hadjáratok hazahívása</button>`:''}<button ${c.demo&&!r.guards?'class="primary"':''} onclick="go('barracks')">${c.demo?'Emberek a Helyőrségbe':'Felszerelés a laktanyában'}</button>${c.demo?'':`<button onclick="ask('Kifizeted a váltságot?','A váltság ${moneyText(c.tribute)}. Cserébe a támadók elvonulnak.','Kifizetem · ${moneyText(c.tribute)}',()=>doAct('raid_tribute'))" ${+S.state.gold<c.tribute?'disabled':''}>Váltság fizetése<small>${moneyText(c.tribute)}</small></button>`}</div></div>`
 :`<h2>A helyőrség védelme</h2><p class="sub">Most nem közeleg támadás. Ha az őrszemek barbár csapatot látnak, nagyjából három nappal előbb jelzik, és fent, piros mezőben megjelenik, mennyi idő van hátra.</p><h3 style="margin-top:14px">Állandó parancs</h3><p class="sub">Ha betörnek, a katonák eszerint harcolnak. Támadás előtt is átállíthatod.</p><div class="tactics">${orders}</div>`}
 <h2 style="margin-top:22px">Védművek építése</h2><p class="sub">Az új őrtornyok, az árok és a szöges fák a tábor képén is megjelennek. Farönk: <b>${+itemBySlug('log').qty} db</b> · CSP: <b>${S.state.csp}</b></p><div class="grid">${palisadeCard()}${shut('palisade')&&!S.mapAdmin?'':['tower','ballista','ditch','abatis'].map(workCard).join('')}</div>
 <h2 style="margin-top:22px">Emberek és segítség</h2><div class="grid">${digCard()}<div class="card"><h3>Őrség</h3><p>Őrségben a Helyőrségben: <b>${S.soldiers.filter(s=>+s.squad===0&&!s.busy).length} katona</b></p><p class="sub">Ők fogadják elsőként a betörőket, +${Math.round(S.rules.guard.attack*100)}% támadással és +${S.rules.guard.defense} védelemmel.</p><button onclick="go('barracks')">Laktanya</button></div><div class="card"><h3>${shut('diplomacy')?padlock+' ':''}Segítség a szomszédoktól</h3><p class="sub">Segítségnyújtási szerződéssel a szomszéd helyőrség harcosokat küld, amikor betörés fenyeget.</p><p>${S.treaties.some(t=>t.kind==='aid')?`Szövetségeseid: <b>${S.treaties.filter(t=>t.kind==='aid').map(t=>esc(S.relations.find(r=>+r.id===+t.relation_id)?.name||'')).join(', ')}</b>`:'Még nincs ilyen szerződésed.'}</p><button onclick="diploTab='garrisons';go('diplomacy')">Diplomácia</button></div></div>${spyPanel()}`
}
/** [TÁMADÁSNAPLÓ] Minden eddigi betörés hónapok szerint, a legfrissebb elöl. A Védelem oldal tetején lévő gomb nyitja. */
async function raidLog(top=0){
 let list;try{list=(await api('raid_log')).list}catch(e){return toast(e.message,true)}
 if(raidNew()){S.state.raid_seen=+S.raid.last.id;api('raid_seen',{id:+S.raid.last.id}).catch(()=>{});$('.raid-top button')?.classList.remove('primary')}
 const n=k=>list.filter(x=>x.status===k).length,months=Map.groupBy?Map.groupBy(list,x=>x.date.replace(/ \d+\.$/,'')):list.reduce((m,x)=>{const k=x.date.replace(/ \d+\.$/,'');return m.set(k,[...(m.get(k)||[]),x])},new Map());
 const mark={won:['Visszaverve','good'],lost:['Betörtek','bad'],paid:['Váltság','']},row=x=>{const [w,c]=mark[x.status],text=x.status==='paid'?`Elvonultak${x.tribute?`, kifizetett váltság: ${moneyText(x.tribute)}`:', mert kifizettétek a váltságot'}.`:x.lines?`${x.demo?'':`${x.slain} támadó esett el. `}${x.status==='won'?'Eredmény':'Veszteség'}: ${esc(x.lines.join(', ')||'semmi')}. Kórházba került: ${x.wounded?x.wounded+' katona':'senki'}.${x.tactic?` Parancs: ${x.tactic.toLowerCase()}.`:''}`:esc(x.text)||'Erről a csatáról nem maradt részletes feljegyzés.';
  return `<article class="raid-row ${x.status}"><div class="raid-day"><b>${x.date.match(/(\d+)\.$/)[1]}.</b><small>${x.approx?'kb. ':''}${x.day}. nap</small></div><div><div class="title-row"><b>${esc(x.tribe)}${x.demo?'':` · ${x.strength} harcos`}</b><span class="raid-mark ${c}">${w}</span></div><p>${text}</p>${x.report?`<button class="small" onclick="raidLogOpen(${x.id})">Csatajelentés</button>`:''}</div></article>`};
 openModal(`<div class="raid-log"><div class="title-row"><h2>Eddigi támadások</h2><button class="small" onclick="closeModal()">Bezárás</button></div>${list.length?`<div class="needs"><span class="need">Visszaverve <b class="good">${n('won')}</b></span><span class="need">Betörtek <b class="bad">${n('lost')}</b></span><span class="need">Váltság <b>${n('paid')}</b></span></div>${[...months].map(([m,l])=>`<h3>${m[0].toUpperCase()+m.slice(1)}</h3>${l.map(row).join('')}`).join('')}`:'<p class="notice">A helyőrséget eddig még nem érte támadás. Ha betörnek, itt dátum szerint visszanézheted, ki támadott és mi lett a vége.</p>'}</div>`);
 $('#modal .modalbox').scrollTop=top;
}
async function raidLogOpen(id){const top=$('#modal .modalbox').scrollTop;try{raidSheet((await api('raid_report',{id})).report,null,top)}catch(e){toast(e.message,true)}}
/** A teljes csatajelentés; ha levélből nyílt, a levél gombjaival zárul. */
function raidSheet(r,letter,logTop){
 if(r.camp)return openModal(`<div class="battle-report ${r.won?'win':'loss'}"><div class="eyebrow">RAJTAÜTÉS</div><h2>${r.won?'Szétvertétek a tábort!':'A tábor kitartott'}</h2><p>${esc(r.tribe)}: ${r.strength} harcosból ${r.slain} esett el.${r.won?' A többi szétszaladt.':' A megmaradtak a helyükön vannak: amíg nem állnak tovább, újra megpróbálhatjátok.'}</p>${warband(r.foes,'after')}<div class="status-list"><div><span>Eredmény</span><b class="${r.won?'good':''}">${esc(r.lines.join(', ')||'nincs zsákmány')}</b></div><div><span>Kórházba került</span><b class="${r.wounded.length?'bad':'good'}">${r.wounded.map(w=>`${esc(w.name)} (${w.serious?'súlyos':'könnyű'})`).join(', ')||'senki'}</b></div>${r.bruised.length?`<div><span>Elesett, de talpra állt</span><b>${esc(r.bruised.join(', '))}</b></div>`:''}<div><span>A csapat hazaér</span><b>${r.hours} óra múlva</b></div></div>${deedsTable(r.fighters)}${roundsList(r.rounds,'mieink','barbárok')}<div class="btnrow"><button class="primary" onclick="closeModal()">Tovább</button>${r.wounded.length?`<button onclick="closeModal();go('hospital')">Kórház</button>`:''}</div></div>`);
 openModal(`<div class="battle-report ${r.won?'win':'loss'}"><div class="eyebrow">BARBÁR BETÖRÉS</div><h2>${r.demo?r.won?'Elűztétek a portyázót!':'A portyázó átjutott':r.won?'Visszavertétek őket!':'Betörtek a helyőrségbe'}</h2><p>${r.demo?r.won?'Az első barbár kudarcot vallott. De most már tudják, hol vagytok: legközelebb egy egész csapat jöhet. Erősítsétek a palánkot, és tartsatok embereket a Helyőrségben.':'Most csak egy volt, és kevés kárt tett. Legközelebb egy egész csapat jöhet: építsetek palánkot, és tartsatok embereket a Helyőrségben.':`${esc(r.tribe)}: ${r.strength} támadóból ${r.slain} esett el.${r.fled?' A többi elmenekült.':''}`}</p>${warband(r.foes,'after')}<div class="status-list"><div><span>${r.won?'Eredmény':'Veszteség'}</span><b class="${r.won?'good':'bad'}">${esc(r.lines.join(', '))}</b></div><div><span>Kórházba került</span><b class="${r.wounded.length?'bad':'good'}">${r.wounded.map(w=>`${esc(w.name)} (${w.serious?'súlyos':'könnyű'})`).join(', ')||'senki'}</b></div>${r.bruised.length?`<div><span>Elesett, de talpra állt</span><b>${esc(r.bruised.join(', '))}</b></div>`:''}${r.allies.length?`<div><span>Segítséget küldött</span><b>${esc(r.allies.join(', '))}</b></div>`:''}</div>
 ${r.fighters.length?`${deedsTable(r.fighters)}${roundsList(r.rounds,'védők','támadók')}`:'<p class="sub">Senki sem volt itthon, aki megvédje a helyőrséget.</p>'}${letter?letterButtons(letter):logTop!==undefined?`<div class="btnrow"><button class="primary" onclick="raidLog(${logTop})">← Vissza a listához</button><button onclick="closeModal()">Bezárás</button></div>`:`<div class="btnrow"><button class="primary" onclick="closeModal()">Tovább</button>${r.wounded.length?`<button onclick="closeModal();go('hospital')">Kórház</button>`:''}</div>`}</div>`)}

// [KÓRHÁZ] Építés, orvosok, gyógyuló katonák.
const heroArt=(img,title,text,badge='',extra='')=>`<div class="training-hero"><img src="${asset(img)}" alt=""><div style="flex:1"><h2>${title}</h2><p class="sub">${text}</p>${extra}</div>${badge}</div>`;
/** Mit ad az épület a férőhelyen felül, szintenként. A short csak a következő néhány szintet mutatja. */
const perkList=(key,short)=>{const lv=+S.buildings.find(b=>b.building_key===key).level;return `<ul class="perks">${Object.entries(S.rules.buildingPerks[key]||{}).filter(([n],i,all)=>!short||all.length<7||+n>=Math.min(lv,all.length-3)&&+n<=Math.max(lv,1)+3).map(([n,[name,text]])=>`<li class="${lv>=n?'on':''}"><i title="${n}. szint">${lv>=n?'✓':n}</i><span><b>${name}:</b> ${text}</span></li>`).join('')}</ul>`};
function upgradeCost(key){const b=S.buildings.find(x=>x.building_key===key),c=S.rules.buildings[key],n=Math.max(1,+b.level),free=S.freeHospital;return {b,free,log:free?0:Math.ceil(c.log*n*(1-Math.min(50,S.bonus.build||0)/100)),csp:free?0:c.csp*n}}
/** Fejlesztés gombja az árával; ugyanez látszik az Építőudvarban és az épület oldalán. */
function upgradeButton(key,label,small=false){const {b,free,log,csp}=upgradeCost(key),logs=+itemBySlug('log').qty,started=paidFor('build:'+key)>0;if(+b.level>=(S.rules.buildingMax[key]??99))return '<p class="sub">A legmagasabb szinten van.</p>';const gate=researchGate(key,+b.level+1,'build:'+key);if(gate)return gateNote(gate);
 return `<p class="sub">Ár: ${free?'<b class="good">ingyenes</b> (admin)':started?`a farönk már beépítve · még ${csp-paidFor('build:'+key)} CSP`:`<span class="${logs<log?'bad':''}">${log} farönk</span> · ${csp} CSP, egyesével is`}</p>${stepButton('build:'+key,csp,label||(+b.level?`Fejlesztés ${+b.level+1}. szintre`:'Felépítés'),`doAct('upgrade_building',{building:'${key}'})`,!started&&logs<log,small)}`}
const hoursText=h=>{h=Math.round(h);const d=Math.floor(h/24);return d?`${d} nap${h%24?` ${h%24} óra`:''}`:`${h} óra`};
/** Orvosi vagy lovászhely: ki szolgál ott, és kit lehet beosztani. */
function postCard(p,free,note){
 const d=S.soldiers.find(s=>+s.id===+p.soldier_id),n=+p.post_key.split('-').pop(),doc=p.role==='doctor',lv=(doc?S.rules.doctorLevels:S.rules.grooms.levels)[n-1],who=doc?'orvos':'lovász';
 return `<div class="card"><h3>${esc(p.label)}</h3>${+p.unlocked!==1?`<p class="sub">${padlock} ${doc?'A kórház':'Az istálló'} ${lv}. szintjén nyílik meg.</p>`:d?`<div class="with-face"><div><p><b>${esc(d.name)}</b> szolgálatban van.</p><p class="sub">${note}</p><button onclick="doAct('post_clear',{post:'${p.post_key}'})">Felmentés</button></div><span class="face" title="${esc(d.name)}">${bust(d)}</span></div>`:free.length?`<label class="field">Szabad ${who}<select id="doc_${p.post_key}" data-keep>${free.map(s=>`<option value="${s.id}">${esc(s.name)} · ${esc(squadName(s.squad))}</option>`).join('')}</select></label><button class="primary" onclick="doAct('post_assign',{post:'${p.post_key}',soldier_id:$('#doc_${p.post_key}').value})">Beosztás</button>`:`<p class="sub">Nincs szabad ${doc?'orvosod':'lovászod'}. ${note}</p><button onclick="${shut(doc?'doctor':'')?"lockInfo('doctor')":`schoolGo('${doc?'doctor':'groom'}')`}">${doc?'Orvos':'Lovász'} képzése</button>`}</div>`
}
function hospital(){
 const h=S.hospital,H=S.rules.heal,b=S.buildings.find(x=>x.building_key==='hospital'),built=+b.level>0,free=S.soldiers.filter(s=>!s.busy&&S.doctors.includes(+s.id)),pct=n=>Math.round((1-(1-H.doctor)**n)*100);
 view('Kórház',`<div class="panel">${heroArt('hospital_tent.webp',built?`Kórház · ${b.level}. szint`:'A kórház még nem épült fel','A csatában elesett katonák nem halnak meg: ide kerülnek, és felépülésük után maguktól visszatérnek az alakulatukhoz.',built?`<div class="count-badge">${S.wounded.length}/${h.beds}<small>ágy</small></div>`:'')}
 ${built?`<div class="grid"><div class="card"><h3>Gyógyulási idő</h3><div class="status-list"><div><span>Könnyű seb</span><b>${hoursText(H.light/h.speed)}</b></div><div><span>Súlyos seb</span><b>${hoursText(H.serious/h.speed)}</b></div><div><span>Súlyos, ha nem jut ágy</span><b>${hoursText(H.serious*H.none)}</b></div><div><span>Szolgálatban</span><b class="${h.doctors?'good':''}">${h.doctors} orvos${h.doctors?` · −${pct(h.doctors)}% idő`:''}</b></div></div></div>
 ${S.posts.filter(p=>p.role==='doctor').map(p=>postCard(p,free,`Minden orvos ${Math.round(H.doctor*100)}%-kal rövidíti a hátralévő gyógyulási időt.`)).join('')}<div class="card"><h3>Bővítés</h3><p class="sub">Tizenkét szint: először ágyak és orvosi helyek, a végén műszerek, kert és fürdő.</p>${perkList('hospital')}${upgradeButton('hospital')}</div></div>`:`<div class="storybeat">Kórház nélkül egy súlyos seb ${hoursText(H.serious*H.none)} alatt gyógyul, kórházi ágyon ${hoursText(H.serious)} alatt. Minden szolgálatban lévő orvos további ${Math.round(H.doctor*100)}%-kal rövidíti az időt.</div>${upgradeButton('hospital','Kórház felépítése')}`}
 <h3 style="margin-top:20px">Sebesültek</h3><div class="grid">${S.wounded.map(w=>{const s=S.soldiers.find(x=>+x.id===+w.soldier_id),full=60*(+w.serious?H.serious:H.light);return `<div class="card patient ${+w.serious?'serious':''}"><div class="with-face small"><div><b>${esc(s.name)}</b> <span class="pill">${+w.serious?'súlyos':'könnyű'} seb</span><br><small>${esc(s.unit)} · ${esc(squadName(s.squad))} · ${w.bed?'kórházi ágyon':'<span class="bad">ágy nélkül, lassabban gyógyul</span>'}</small></div><span class="face">${bust(s)}</span></div>${bar((1-w.minutes/full)*100)}<small>Felépül: <b>${timer(w.heals_at)}</b> múlva</small></div>`}).join('')||'<p class="sub">Most nincs sebesülted.</p>'}</div>${back()}</div>`)
}

// [ÉPÍTŐUDVAR] Minden fejleszthető épület. Leírás, kép, a férőhely neve, név a táborképen.
const BUILD_INFO={research:['Itt kutatjátok ki az új technológiákat, és itt születnek a saját tervrajzok.','camp_research.webp','','Kutatósátor']};
function buildings(){
 const info={...BUILD_INFO,training:['Itt nyílnak meg az új csapatnemek, és itt tanulnak harcmodorokat a vezetőid.','training_ground.webp',''],barracks:['Szintenként +5 férőhely katonáknak.','barracks_tent.webp','férőhely'],warehouse:['Szintenként +10 tárolóhely.','warehouse_building.webp','tárolóhely'],stable:['Szintenként +2 hely a lovaknak.','stable_building.webp','ló'],hospital:['Ide kerülnek a sebesültek. Tizenkét szinten ágyak, orvosi helyek, műszerek és fürdő.','hospital_tent.webp','ágy'],smithy:['Itt fejlődnek a fegyverek, sisakok és pajzsok vasérccel és faszénnel.','smithy_workshop.webp','']},logs=+itemBySlug('log').qty;
 view('Építőudvar',`<div class="panel"><h2>Helyőrségi épületek</h2><p class="sub">A fejlesztéshez farönk és CSP kell. Farönk: <b>${logs} db</b> · küldj embereket fát vágni egy felfedezett erdőbe, vagy vegyél a kereskedőtől.</p><div class="grid">${['barracks','training','smithy','research','stable','hospital','warehouse'].map(k=>S.buildings.find(b=>b.building_key===k)).filter(Boolean).map(b=>{const [text,img,unit]=info[b.building_key],lv=+b.level,cap=n=>b.building_key==='hospital'?S.rules.hospitalBeds[n]:+b.base_capacity+(n-1)*b.capacity_per_level,lock=PAGE_LOCK[b.building_key];
 return `<article class="card ${lv?'':'locked'}"><div class="building-art"><img src="${asset(img)}" alt=""></div><div class="eyebrow">${lv?lv+'. SZINT':'MÉG NEM ÉPÜLT FEL'}</div><h3>${esc(b.name)}</h3><p class="sub">${text}</p>${perkList(b.building_key,1)}${!unit||lv>=(S.rules.buildingMax[b.building_key]??99)?'':`<p>${lv?`<b>${cap(lv)}</b> → `:''}<b class="good">${cap(lv+1)}</b> ${unit}</p>`}${b.building_key==='stable'&&!lv?'<p class="good">Két lóval nyit.</p>':''}${shut(lock)&&!S.mapAdmin?lockCard(lock):upgradeButton(b.building_key)}</article>`}).join('')}</div>
 <div class="message tip" style="margin-top:22px"><b>A védművek a kapunál épülnek</b><p>A palánk, az őrtornyok, a nyílvetők, az árok és a szöges fák építése átkerült a Védelem oldalra. A tábor képén a kapura kattintva nyílik meg.</p><button class="small" onclick="go('defence')">Irány a kapu</button></div><h2 style="margin-top:22px">Kerékgyártó műhely</h2><p class="sub">A távoli hadjáratokhoz kerék és szekér is kell. Itthon elkészítve olcsóbb, mint a kereskedőnél. Egyelőre a katapultot is itt ácsolják.</p>${shut('campaign')?lockCard('campaign'):''}<div class="grid">${shut('palisade')&&!S.mapAdmin?'':workCard('catapult')}${shut('campaign')?'':Object.entries(S.rules.crafts).map(([slug,c])=>{const i=itemBySlug(slug),ok=Object.entries(c.items).every(([k,n])=>+itemBySlug(k).qty>=n);return `<article class="card item-card"><div class="item-image"><img src="${asset(i.image)}" alt=""></div><div class="item-body"><b>${esc(c.name)}</b><small>Raktárban: ${i.qty} db</small><div class="needs">${Object.entries(c.items).map(([k,n])=>{const m=itemBySlug(k);return `<span class="need ${+m.qty>=n?'ok':'missing'}"><img src="${asset(m.image)}" alt="${esc(m.name)}" title="${esc(m.name)}">${m.qty}/${n}</span>`}).join('')}</div>${stepButton('craft:'+slug,c.csp,'Elkészítés',`doAct('craft',{item:'${slug}'})`,!fromStore('craft:'+slug,ok))}</div></article>`}).join('')}</div>${back()}</div>`)
}

const ITEM_NOTES={supplies:'Zsoldnapkor 5 katonánként 1 láda fogy, télen több · a mezőkről jön',log:'Építkezéshez és a műhelybe · favágásból',brushwood:'Tábortűzhöz és hadjáratra · az úton elfogy',wheel:'Hadjárathoz és szekérhez kell',cart:'A moesiai hadjárathoz kell',iron_ore:'Erdei és hegyi utakról · a kovácsműhelybe és a katapulthoz',coal:'Erdei és hegyi utakról · a kovácsműhely tüzéhez',gem:'Hegyi bányászatból és barlangokból · a 3. szintű kutatásoktól kell',ruby:'Hegyi bányászatból és barlangokból, ritkább · a 4. szintű kutatásoktól kell'};
/** A raktár négy tárolója: mindegyik szint helyet ad, a raktár fejlesztése nélkül. */
function racksPanel(){
 const R=S.rules.racks,max=S.rules.rackMax,lv=k=>+S.state['rack_'+k]||0,sum=Object.entries(R).reduce((n,[k,r])=>n+r.space*lv(k),0);
 return `<h3 style="margin-top:22px">Tárolók</h3><p class="sub">Jobb pakolás, több hely: mindegyik külön fejleszthető ${max}. szintig, a raktár bővítése nélkül. Most összesen <b class="good">+${sum} hely</b>. Farönk: <b>${+itemBySlug('log').qty} db</b> · CSP: <b>${S.state.csp}</b></p><div class="grid racks">${Object.entries(R).map(([k,r])=>{const n=lv(k),t=Math.ceil((n+1)/2),job='build:rack_'+k,started=paidFor(job)>0,free=S.mapAdmin,items=Object.entries(r.items).map(([s,q])=>[itemBySlug(s),q*t]),ok=items.every(([i,q])=>+i.qty>=q);return `<div class="card"><div class="building-art"><img src="${asset(r.image)}" alt="" loading="lazy"></div><div class="eyebrow">${n?`${n} / ${max}. SZINT`:'MÉG NINCS'}</div><h3>${r.name}</h3><p class="sub">${r.text}</p><p>${n?`Most: <b class="good">+${n*r.space} hely</b> · `:''}minden szint +${r.space} hely</p>${n>=max?'<p class="good">A legmagasabb szinten van.</p>':`<p class="sub">Ár: ${free?'<b class="good">ingyenes</b> (admin)':started?`az anyag már beépítve · még ${r.csp*t-paidFor(job)} CSP`:`${items.map(([i,q])=>`<span class="${+i.qty<q?'bad':''}">${q} ${esc(i.name.toLowerCase())}</span> · `).join('')}${r.csp*t} CSP, egyesével is`}</p>${stepButton(job,free?0:r.csp*t,n?`Fejlesztés ${n+1}. szintre`:'Elkészítés',`doAct('build_rack',{rack:'${k}'})`,!free&&!started&&!ok)}`}</div>`}).join('')}</div><h3 style="margin-top:22px">Készlet</h3>`
}
// [RAKTÁR KÉPERNYŐ] Készlet és kereskedő. Az árak a game-rules.php GAME_PRICES táblájában vannak.
function store(){
 const cap=+S.state.inventory_capacity,full=used()>=cap,kinds={weapon:'Fegyver',bow:'Íj, a sagittariusnak',armor:'Vért',boots:'Cipő',helmet:'Sisak, katonának is',shield:'Pajzs, közelharcosnak is',resource:'Nyersanyag'},shown=S.items.filter(i=>S.mapAdmin||+i.qty||i.category==='resource'&&i.slug===i.base).sort((a,b)=>(b.category==='resource')-(a.category==='resource'));
 view('Raktár',`<div class="panel"><div class="title-row"><div><h2>Raktár és piac</h2><p class="sub">A felszerelés a laktanyában adható oda a katonáknak. ${merchantHere()?'<b class="good">Itt a kereskedő: ma jobbak az árak.</b>':'A piacon árut mindig vehetsz és eladhatsz. Amikor a vándorkereskedő itt van, jobbak az árak.'} Fegyvert, vértet és más felszerelést nem lehet venni vagy eladni: ilyet az ösvények végén találhattok, vagy a Kovácsműhely készít.</p></div><div class="count-badge ${full?'bad':''}">${used()}/${cap}<small>tárolóhely</small></div></div><div style="margin-top:10px">${bar(used()/cap*100,full)}</div>${merchantBox()}${racksPanel()}<div class="grid">${shown.map(i=>{const p=S.prices[i.slug];if(shut('campaign')&&['wheel','cart'].includes(i.slug))return lockCard('campaign',i.name);return `<div class="card item-card ${+i.qty?'':'empty'}"><div class="item-image"><img src="${asset(i.image)}" alt=""></div><div class="item-body"><b>${esc(i.name)}</b><small>${ITEM_NOTES[i.slug]?ITEM_NOTES[i.slug]:i.category==='ring'?'A parancsnoknak'+(bonusText(i.bonus)?' · '+bonusText(i.bonus):''):S.rules.perks[i.slug]?'Eszköz · '+S.rules.perks[i.slug]:(kinds[i.category]||'Felszerelés')+(bonusText(i.bonus)?' · '+bonusText(i.bonus):'')}</small><span>${i.qty} db</span>${p?`<div class="btnrow">${p[0]?`<button class="small" onclick="doAct('market_buy',{item_id:${i.id}})" ${full||+S.state.gold<p[0]?'disabled':''}>Vesz ${money(p[0])}</button>`:''}${p[1]?`<button class="small" onclick="doAct('market_sell',{item_id:${i.id}})" ${+i.qty?'':'disabled'}>Elad ${money(p[1])}</button>`:''}</div>`:''}</div></div>`}).join('')}</div>${back()}</div>`)
}
// [KOVÁCSMŰHELY] Minden darabnak két útja van: a színe és a szintje. A szabályok a game-forge.php tábláiban vannak.
let smithTab='upgrade',forgeTab='',smithGroup='',newGroup='weapon';
const SMITH_GROUPS={weapon:['Fegyver','weapon_short_sword.png'],bow:['Íj','item_simple_bow.webp'],armor:['Vért','item_leather.png'],shield:['Pajzs','item_shield_1.webp'],helmet:['Sisak','item_helmet_1.webp'],boots:['Cipő','item_boots.png']};
const smithLevel=()=>+S.buildings.find(x=>x.building_key==='smithy').level,planPages=k=>+S.plans[k]||0,planKnown=k=>!S.rules.smith.plans[k]||S.mapAdmin||planPages(k)>=S.rules.smith.plans[k].pages;
const cap1=t=>t[0].toUpperCase()+t.slice(1),colorName=c=>c?S.rules.smith.colors[c].name:'sima';
/** Egy változat neve, képe és bónusza akkor is, ha még senkinek sincs ilyen. Ugyanígy számol a game_gear_gain. */
function gearInfo(base,color,plus,fit=''){
 const b=S.rules.smith.bases[base];
 return {name:itemBySlug(base).name+(color?`, ${colorName(color)} fényű`:'')+(plus?` +${plus}`:'')+(fit?` (${S.rules.fits[fit].tag})`:''),image:gearImage(base,color),plus,bonus:gearStats(base,color,plus,S.rules.smith.sheets[base],fit)}
}
const gearImage=(base,color)=>{const b=S.rules.smith.bases[base];return color?`gear_${b.gear||base}_${color}.webp`:b.image};
/** Egy változat hat értéke egy tárgylap alapján: alap + szabályos fejlődés + a lap ráadása. Ugyanígy számol a game_item_stats. */
function gearStats(base,color,plus,sheet,fit=''){
 const R=S.rules.smith,b=R.bases[base],step=color?1+Object.keys(R.colors).indexOf(color):0,g=[0,0,0];
 if(b){if(color)R.gain[b.group][color].forEach((v,i)=>g[i]+=v);g[R.main[b.group]]+=Math.round(R.plusGain[b.group][plus]*R.factor[color||''])}
 return Object.fromEntries(Object.keys(R.stats).map((k,i)=>[k,Math.round((+sheet.base[k]+(g[i]||0)+sheet.plus[k]*plus+sheet.color[k]*step+(S.rules.fits[fit]?.stats[k]||0))*100)/100]))
}
const gearPic=(i,cls='')=>`<span class="smith-pic ${cls}"><img src="${asset(i.image)}" alt="">${+i.plus?`<em>+${i.plus}</em>`:''}</span>`;
/** Amennyivel az új darab többet ad a réginél. */
const bonusGain=(a,b)=>bonusText(Object.fromEntries(Object.keys(b).map(k=>[k,Math.round(((+b[k]||0)-(+a[k]||0))*100)/100])));
/** Minden darab, amit ebből a fajtából birtokolsz: raktár (0), parancsnok (−1), katonák. */
function forgePieces(base){
 const list=[];for(const i of S.items.filter(i=>i.base===base)){if(+i.qty)list.push({i,who:0,owner:`Raktár · ${i.qty} db`,away:false});if(S.commanderEquipment.some(x=>+x.item_id===+i.id))list.push({i,who:-1,owner:'A parancsnokon',away:false});
  for(const g of S.gear.filter(g=>+g.item_id===+i.id)){const s=S.soldiers.find(x=>+x.id===+g.soldier_id);if(s)list.push({i,who:+s.id,owner:`${esc(s.name)} · ${esc(squadName(s.squad))}`,away:s.busy})}}
 const busy=p=>Object.keys(S.progress).some(j=>j.startsWith(`forge:${p.who}:${p.i.slug}:`)),best=p=>+p.i.bonus.strength+ +p.i.bonus.defense+ +p.i.bonus.speed;
 return list.sort((a,b)=>busy(b)-busy(a)||best(b)-best(a))
}
/** Hozzávalók, zárak és gomb egy munkához. Ha valami hiányzik, itt derül ki, hogy mi. */
function forgeWork(job,rule,plan,label,action,away=false){
 rule={...rule,gold:Math.ceil((rule.gold||0)*(1-Math.min(50,S.bonus.smithgold||0)/100))};const lv=smithLevel(),have=k=>+itemBySlug(k).qty,started=paidFor(job)>0,free=freeJob(job),P=plan&&S.rules.smith.plans[plan],locks=[];
 if(rule.level>lv)locks.push(`<p class="forge-lock">${padlock} ${rule.level}. szintű Kovácsműhely kell, a tiéd ${lv}. szintű.</p>`);
 if(plan&&!planKnown(plan))locks.push(`<p class="forge-lock">${padlock} ${planPages(plan)?`Hiányos a tervrajz: <b>${esc(P.name)}</b>, ${planPages(plan)}/${P.pages} lap.`:'Tervrajz kell hozzá, de még egyetlen lapja sincs meg.'} <button class="linkish" onclick="smithTab='plans';smithy()">Tervrajzok</button></p>`);
 if(locks.length)return locks.join('');
 const poor=!free&&!started&&(Object.entries(rule.items).some(([k,n])=>have(k)<n)||+S.state.gold<rule.gold);
 return `<div class="needs">${free?'<span class="need ok">Admin módban ingyenes</span>':started?'<span class="need ok">✓ az anyag már a kohóban</span>':Object.entries(rule.items).map(([k,n])=>`<span class="need ${have(k)>=n?'ok':'missing'}"><img src="${asset(itemBySlug(k).image)}" alt="">${esc(itemBySlug(k).name)} ${have(k)}/${n}</span>`).join('')+`<span class="need ${+S.state.gold>=rule.gold?'ok':'missing'}">${COIN} ${money(rule.gold)}</span>`}</div>${away?'<p class="sub">A gazdája most nincs itthon.</p>':''}${stepButton(job,rule.csp,label,action,poor||away)}`
}
function forgeCard(p){
 const R=S.rules.smith,{base,color,plus,fit}=p.i,order=Object.keys(R.colors),nc=order[order.indexOf(color)+1],np=+plus+1,call=line=>`doAct('forge',{item:'${p.i.slug}',who:${p.who},line:'${line}'})`,job=line=>`forge:${p.who}:${p.i.slug}:${line}`;
 const way=(title,from,to,next,work)=>`<section class="forge-way"><div class="way-head"><b>${title}</b><span>${from} → <strong>${to}</strong></span></div>${next?`<div class="forge-next">${gearPic(next)}<span>${esc(next.name)}<b class="good">${bonusGain(p.i.bonus,next.bonus)}</b></span></div>`:''}${work}</section>`;
 return `<article class="forge-card"><div class="forge-have">${gearPic(p.i,'large')}<div><h4>${esc(p.i.name)}</h4><small>${p.owner}</small><p>Most ezt adja: <b>${bonusText(p.i.bonus)||'semmit'}</b></p></div></div><div class="forge-ways">
 ${nc?way('Szín',colorName(color),planKnown(`${base}_${nc}`)?colorName(nc):'?',planKnown(`${base}_${nc}`)?gearInfo(base,nc,+plus,fit):null,forgeWork(job('color'),R.colors[nc],`${base}_${nc}`,`Legyen ${colorName(nc)}`,call('color'),p.away)):'<section class="forge-way done"><div class="way-head"><b>Szín</b><span>✓ piros, a legerősebb</span></div></section>'}
 ${R.plus[np]?way('Szint',`+${plus}`,`+${np}`,gearInfo(base,color,np,fit),forgeWork(job('plus'),R.plus[np],'',`Erősítés +${np}-re`,call('plus'),p.away)):'<section class="forge-way done"><div class="way-head"><b>Szint</b><span>✓ +5, a legmagasabb</span></div></section>'}${fitBox(p)}</div></article>`
}
/** Kiegészítők egy darabhoz: egy fér rá, a régi helyére új kerülhet. A kutatás nyitja meg őket. */
const fitTech=k=>Object.entries(ALL_NODES('research')).find(([,t])=>t.fit===k)[0];
function fitBox(p){
 const {base,color,plus,fit,slug}=p.i,F=S.rules.fits,mine=Object.entries(F).filter(([,f])=>f.group===S.rules.smith.bases[base].group),known=k=>S.mapAdmin||S.research.done.includes(fitTech(k)),on=mine.filter(([k])=>k!==fit&&known(k)),off=mine.filter(([k])=>!known(k));if(!mine.length)return '';
 return `<section class="forge-way fits"><div class="way-head"><b>Kiegészítő</b><span>${fit?`rajta: <strong>${F[fit].name}</strong> (${bonusText(F[fit].stats)})`:'még nincs rajta, egy fér rá'}</span></div><div class="fit-list">${on.map(([k,f])=>`<div><span><b>${f.name}</b><small class="good">${bonusText(f.stats)}</small>${fit?`<small>a mostani helyére: ${F[fit].name}</small>`:''}</span><div>${forgeWork(`forge:${p.who}:${slug}:fit_${k}`,f,'',fit?'Csere':'Felszerelés',`doAct('forge',{item:'${slug}',who:${p.who},line:'fit_${k}'})`,p.away)}</div></div>`).join('')}${off.length?`<p class="forge-lock">${padlock} Még kikutatható: ${off.map(([k,f])=>`<button class="linkish" onclick="researchGo('${fitTech(k)}')">${f.name}</button> (${bonusText(f.stats)})`).join(', ')}</p>`:''}</div></section>`
}
/** Egy tárgyfajta erőtáblája: jobbra a +1…+5, felfelé a színek, a jobb felső sarok a legerősebb. Egy szín sora a tervrajzával nyílik meg. */
function forgeTable(base){
 const R=S.rules.smith,lv=smithLevel(),b=R.bases[base],main=['strength','defense','speed'][R.main[b.group]],word=['erő','védelem','ügyesség'][R.main[b.group]],have=new Set(forgePieces(base).map(p=>`${p.i.color}:${+p.i.plus}`));
 const open=['',...Object.keys(R.colors)].filter(c=>!c||planKnown(`${base}_${c}`)||[...have].some(k=>k.startsWith(c+':'))),hidden=1+Object.keys(R.colors).length-open.length,level=n=>n?R.plus[n].level:0,top=gearInfo(base,'red',5).bonus[main],low=gearInfo(base,'',0).bonus[main];
 return `<div class="forge-grid"><div class="title-row"><div><h4>${esc(b.tab)}: mennyit ér?</h4>${R.sheets[base].text?`<p><em>${esc(R.sheets[base].text)}</em></p>`:''}<p class="sub">A számok: +${word}. Jobbra a szint, felfelé a szín erősít, a jobb felső sarokban van a legerősebb.</p></div><img src="${asset(gearInfo(base,open.at(-1),0).image)}" alt=""></div><div class="table-wrap"><table><tbody>${[...open].reverse().map(c=>`<tr class="${c||'plain'}"><th><i></i>${cap1(colorName(c))}${c&&R.colors[c].level>lv?`<small>${R.colors[c].level}. szintű műhely</small>`:''}</th>${[0,1,2,3,4,5].map(n=>{const g=gearInfo(base,c,n),v=g.bonus[main],mine=have.has(`${c}:${n}`);return `<td class="${mine?'mine':''} ${level(n)>lv||c&&R.colors[c].level>lv?'far':''}" style="--k:${Math.round(8+58*(v-low)/Math.max(1,top-low))}%" title="${esc(g.name)}: ${bonusText(g.bonus)||'semmi'}">${signed(v)}${mine?'<em title="Ilyened van">●</em>':''}</td>`}).join('')}</tr>`).join('')}</tbody><tfoot><tr><th></th>${[0,1,2,3,4,5].map(n=>`<th>${n?'+'+n:'alap'}${level(n)>lv?`<small>${level(n)}. szint</small>`:''}</th>`).join('')}</tr></tfoot></table></div><p class="sub">● ilyened van · halvány: erősebb műhely kell hozzá${hidden?` · ${padlock} még ${hidden} szín rejtve: a tervrajza nyitja meg a sorát`:''}</p></div>`
}
function smithUpgrade(){
 const R=S.rules.smith,owned=Object.keys(R.bases).map(k=>[k,forgePieces(k)]).filter(([,l])=>l.length||S.mapAdmin);if(!owned.length)return '<p class="sub">Nincs egyetlen fejleszthető darabod sem.</p>';
 const count=l=>l.reduce((n,p)=>n+(p.who?1:+p.i.qty),0),of=g=>owned.filter(([k])=>R.bases[k].group===g),kinds=smithGroup?of(smithGroup):[],list=kinds.find(([k])=>k===forgeTab)?.[1];
 const groups=Object.entries(SMITH_GROUPS).map(([g,[n,img]])=>{const l=of(g),all=l.reduce((a,[,x])=>a+count(x),0),on=g===smithGroup;return `<button class="${on?'on':''}" aria-expanded="${on}" onclick="smithGroup='${on?'':g}';forgeTab='';smithy()" ${l.length?'':'disabled'}><img src="${asset(img)}" alt=""><b>${n}</b><small>${all?all+' db':l.length?'még nincs':'nincs ilyened'}</small></button>`}).join('');
 return `<div class="message tip"><b>Így működik</b><p>Minden darabot kétféleképpen erősíthetsz, tetszőleges sorrendben. A <b>színe</b> sárgától pirosig fejlődik, a <b>szintje</b> +1-től +5-ig. Színváltáskor a szint megmarad: a zöld +3 kardból kék +3 lesz. A legerősebb a piros +5. Ezen felül minden darabra kerülhet egy <b>kiegészítő</b>, amelyet a Kutatósátorban kell kikutatni.</p></div>
 <h3 style="margin-top:14px">1. Mit fejlesztesz?</h3><div class="forge-kinds types">${groups}</div>${!smithGroup?'<p class="sub">Válassz egy típust, és lenyílnak a hozzá tartozó tárgyak.</p>':`<div class="forge-kinds kinds">${kinds.map(([k,l])=>`<button class="${k===forgeTab?'on':''}" aria-pressed="${k===forgeTab}" onclick="forgeTab='${k}';smithy()"><img src="${asset(R.bases[k].image)}" alt=""><b>${esc(R.bases[k].tab)}</b><small>${count(l)?count(l)+' db':'–'}</small></button>`).join('')}</div>${list?'':'<p class="sub">Kattints egy tárgyra: megmutatja, kinél és hol van belőle.</p>'}`}
 ${!list?'':`${forgeTable(forgeTab)}
 <h3 style="margin-top:14px">2. Válassz darabot és utat</h3><p class="sub">Nem kell levenni: a katonánál vagy a parancsnoknál lévő darab is fejleszthető, amíg a gazdája itthon van. A raktárból egyszerre egy darab készül.</p>${list.map(forgeCard).join('')||'<p class="notice">Ebből a fajtából még nincs egyetlen darabod sem.</p>'}`}`
}
function smithNew(){
 const R=S.rules.smith,show=Object.entries(R.new).filter(([k])=>R.bases[k].group===newGroup&&(S.mapAdmin||R.known.includes(k)||forgePieces(k).length||paidFor('forge:new:'+k)));return `<div class="message tip"><b>Még egy darab abból, ami már van</b><p>A kovács csak olyan tárgyat tud elkészíteni, amelyből van nálatok minta; egyszerű íjat minta nélkül is. <b>Új fajta felszerelés</b> az ösvények végén kerül elő: minden végigjárt ösvény ${R.gearChance}% eséllyel ad egy darabot, amely eggyel erősebb a legjobbatoknál.</p></div><div class="forge-kinds types">${Object.entries(SMITH_GROUPS).map(([g,[n,img]])=>`<button class="${g===newGroup?'on':''}" aria-pressed="${g===newGroup}" onclick="newGroup='${g}';smithy()"><img src="${asset(img)}" alt=""><b>${n}</b></button>`).join('')}</div>${show.length?'':'<p class="notice">Ebből a típusból még nincs egyetlen darabotok sem.</p>'}<div class="grid">${show.map(([k,n])=>{const i=gearInfo(k,'',0),started=paidFor('forge:new:'+k)>0;return `<article class="card forge-new"><div class="forge-have">${gearPic(i,'large')}<div><h4>${esc(i.name)}</h4><small>${+itemBySlug(k).qty} db sima a raktárban</small><p><b>${bonusText(i.bonus)}</b></p></div></div>${forgeWork('forge:new:'+k,n,'','Elkészítés',`doAct('forge_new',{item:'${k}'})`)}${started&&used()>=+S.state.inventory_capacity?'<p class="bad">A raktár tele van: mielőtt befejezed, csinálj helyet.</p>':''}</article>`}).join('')}</div>`
}

function smithPlans(){
 const R=S.rules.smith,news=S.relations.filter(r=>S.cityPlans[r.id]?.any&&!S.cityPlans[r.id].text.startsWith('A mester nem')),all=Object.entries(R.plans).filter(([k])=>planPages(k)).sort((a,b)=>planPages(b[0])/b[1].pages-planPages(a[0])/a[1].pages),fresh=new Set(planNew().map(x=>x.plan)),last=k=>S.planLog.list.filter(x=>x.plan===k).pop(),card=([k,p])=>{const n=planPages(k),done=n>=p.pages,l=last(k);return `<article class="card plan ${done?'done':''} ${fresh.has(k)?'fresh':''}">${fresh.has(k)?'<span class="new-tag">ÚJ</span>':''}<div class="forge-have">${gearPic({image:gearImage(p.base,p.color)})}<div><h4>${esc(p.name)}</h4><small>Ettől lehet ${colorName(p.color)} fényű ez a tárgyfajta</small></div></div><div class="plan-pages" role="img" aria-label="${n} lap a ${p.pages} közül">${Array.from({length:p.pages},(_,x)=>`<i class="${x<n?'on':''}"></i>`).join('')}<b>${done?'✓ Megvan':`${n}/${p.pages} lap`}</b></div>${l?`<small>${l.day}. nap · ${esc(l.from)}</small>`:''}${done&&l?`<button class="small" onclick="planGo('${k}')">Fejlesztés</button>`:''}</article>`},open=all.filter(([k,p])=>planPages(k)<p.pages),ready=all.filter(([k,p])=>planPages(k)>=p.pages).sort((a,b)=>(last(b[0])?.id||0)-(last(a[0])?.id||0));
 if(fresh.size){api("plans_seen").catch(()=>{})}
 return `<div class="message tip"><b>Tervlapok</b><p>Minden tárgyfajta minden színének külön rajza van. Csak olyan tárgy rajza kerül elő, amelyből <b>már van nálatok</b>, a raktárban vagy valakin. A lapok a világban szétszórva hevernek: utakon, harcokban, városokban, kereskedők csomagjában. Előre senki sem tudja, melyik hol van, de néha hallotok róla valamit. Venni nem lehet őket. Amelyik rajz egyszer teljes, abból több lap nem kerül elő. A frissen szerzettek elöl állnak, <b>ÚJ</b> jellel.</p></div>${news.length?`<h3>Nyomok</h3><div class="grid">${news.map(r=>`<div class="card"><b>${esc(r.name)}</b><p class="sub">${esc(S.cityPlans[r.id].text)}</p><button class="small" onclick="garrisonSheet(${r.id})">Megnézem</button></div>`).join('')}</div>`:''}<h3 style="margin-top:14px">Gyűjtés alatt</h3>${open.length?`<div class="grid">${open.map(card).join('')}</div>`:'<p class="sub">Most egyetlen megkezdett tervrajzotok sincs.</p>'}${ready.length?`<h3 style="margin-top:14px">Kész tervrajzok</h3><div class="grid">${ready.map(card).join('')}</div>`:''}`
}
function smithy(){
 const lv=smithLevel(),have=k=>+itemBySlug(k).qty,intro='Itt erősebb lesz minden fegyver, íj, vért, sisak, pajzs és cipő, és új darabok is készülnek.';
 if(!lv)return view('Kovácsműhely',`<div class="panel">${heroArt('smithy_workshop.webp','A kovácsműhely még nem épült fel',intro)}${upgradeButton('smithy','Kovácsműhely építése')}<h3 style="margin-top:20px">A műhely szintjei</h3>${perkList('smithy')}${back()}</div>`);
 const stock=[['iron_ore','Vasérc'],['coal','Faszén'],['log','Farönk']].map(([k,n])=>`<span class="need"><img src="${asset(itemBySlug(k).image)}" alt="">${n} <b>${have(k)}</b></span>`).join(''),body={upgrade:smithUpgrade,new:smithNew,plans:smithPlans}[smithTab];
 view('Kovácsműhely',`<div class="panel">${heroArt('smithy_workshop.webp',`Kovácsműhely · ${lv}. szint`,intro,'',`<div class="hero-extra"><div style="width:auto;flex:1 1 280px"><b>Készleted</b><div class="needs">${stock}<span class="need">${COIN} <b>${money(S.state.gold)}</b></span><span class="need">${S.state.csp} CSP</span></div><p class="sub">Vasérc és faszén az erdei és hegyi ösvények végén található. <button class="linkish" onclick="go('map2')">Térkép</button> · <button class="linkish" onclick="go('store')">Piac</button></p></div><div><b>A műhely fejlesztése</b>${upgradeButton('smithy','',true)}</div></div><details class="smith-levels"><summary>Mit ad a műhely minden szintje?</summary>${perkList('smithy')}</details>`)}
 <div class="tabs">${[['upgrade','Fejlesztés'],['new','Új darab készítése'],['plans','Tervrajzok'+(planNew().length&&smithTab!=='plans'?` (${planNew().length} új)`:'')]].map(([k,n])=>`<button class="${smithTab===k?'selected':''}" onclick="smithTab='${k}';smithy()">${n}</button>`).join('')}</div><div style="margin-top:12px">${body()}</div>${back()}</div>`)
}
// [ISTÁLLÓ] Férőhely, bővítés, lóvásárlás.
const stableCap=()=>levelOf('stable')?+S.state.horse_places:0;
function stable(){
 const R=S.rules,cap=stableCap(),full=S.horses.length>=cap,care=+S.state.horse_care,noCare=S.horses.length>=care,grooms=S.soldiers.filter(s=>!s.busy&&S.grooms.includes(+s.id)&&!S.posts.some(p=>+p.soldier_id===+s.id)),b=S.buildings.find(x=>x.building_key==='stable');
 if(!+b.level)return view('Istálló',`<div class="panel">${heroArt('stable_building.webp','Az istálló még nem épült fel','A lovak hadjáraton több pénzt hoznak, felderítőúton több leletet találtok velük, és egy katonának saját lovat is adhatsz.')}<div class="storybeat">A szomszéd ménesgazda két lovat ígért, <b>Vihart és Fakót</b>. Amint áll az istálló, elhozza őket.</div>${upgradeButton('stable','Istálló építése')}<h3 style="margin-top:20px">Az istálló szintjei</h3>${perkList('stable')}${back()}</div>`);
 view('Istálló',`<div class="panel">${heroArt('stable_building.webp',`Istálló · ${b.level}. szint`,`Hadjáraton minden ló +${Math.round(R.horseBonus*100)}% pénzt hoz (két katonára egy ló jut), felderítőúton több leletet találtok velük. Az út elfárasztja, itthon naponta ${b.level>4?20:b.level>1?15:10}%-ot pihen. ${R.horseMin}% alatt nem küldhető el.`,`<div class="count-badge ${full?'bad':''}">${S.horses.length}/${cap}<small>ló</small></div>`,`<div class="hero-extra"><div><b>${+b.level<R.buildingMax.stable?`Bővítés: ${cap} → <span class="good">${cap+ +b.capacity_per_level}</span> ló`:`${cap} férőhely`}</b>${upgradeButton('stable','',true)}</div><div><b>Lókereskedő</b><p class="sub">${full?'<span class="bad">Nincs szabad hely, előbb bővítsd az istállót.</span>':noCare?`<span class="bad">Nincs, aki több lovat ellásson: most ${care} lóra futja. Képezz lovászt.</span>`:`Szabad hely: ${Math.min(cap,care)-S.horses.length}`}</p><button class="small" onclick="doAct('horse_buy')" ${full||noCare||+S.state.gold<S.horsePrices[0]?'disabled':''}>Ló vásárlása · ${money(S.horsePrices[0])}</button></div></div>`)}
 <div class="message tip" style="margin-top:14px"><b>Saját ló vagy eques?</b><p>Ha egy lovat egy sima katonához rendelsz, a leszereléséig az övé marad, minden útra vele megy, és +${R.mounted.dexterity} ügyességet, +${R.mounted.constitution} alkatot ad neki. Gyalogos marad, csak gyorsabban felderít. Az igazi lovas az eques: a Gyakorlótéren képezhető a 2. szintű istállótól, sokkal erősebb, de ${R.units.Eques.csp} CSP-be és ennyi pénzbe kerül: ${moneyText(R.units.Eques.gold)}. A képzéséhez egy szabad ló kell innen: az utána az övé, de a helyét az istállóban továbbra is elfoglalja.</p></div><h3 style="margin-top:20px">Lovászok</h3><p class="sub">Lovász nélkül legfeljebb ${R.grooms.free} lovat tudtok ellátni, minden beosztott lovász további ${R.grooms.each} lóról gondoskodik. A lovász közben a seregben is szolgál. Most <b>${care} ló</b> ellátására futja.</p><div class="grid">${S.posts.filter(p=>p.role==='stable_hand').map(p=>postCard(p,grooms,`Öt lóval többet tudtok ellátni, amíg szolgál.`)).join('')}</div><h3 style="margin-top:20px">Az istálló szintjei</h3>${perkList('stable')}
 <h3 style="margin-top:20px">Lovaid</h3><div class="grid">${S.horses.map(h=>`<div class="card horse-card"><div class="horse-art">${horsePic(h)}</div><div class="item-body"><b>${esc(h.name)}</b><span><span class="pill ${h.status==='szabad'?'ok':''}">${h.status==='szabad'&&h.soldier_id?'itthon':esc(h.status)}</span></span>${h.soldier_id?`<small>Gazdája: <b>${esc(S.soldiers.find(s=>+s.id===+h.soldier_id)?.name)}</b></small>`:''}<small>Állapot: ${h.condition}%${+h.condition<R.horseMin?' · pihennie kell':''}</small>${bar(h.condition,+h.condition<R.horseMin)}${h.status==='szabad'&&!h.soldier_id?`<div class="btnrow"><button class="small primary" onclick="giveHorse(${h.id})">Katonához</button><button class="small" onclick="sellHorse(${h.id})">Eladás ${money(S.horsePrices[1])}</button></div>`:''}</div></div>`).join('')||'<p class="sub">Üres az istálló.</p>'}</div>${back()}</div>`)
}

function sellHorse(id){const h=S.horses.find(x=>+x.id===id);ask(`Eladod őt: ${esc(h.name)}?`,`Ennyit kapsz érte: ${moneyText(S.horsePrices[1])}. A ló végleg elhagyja az istállót.`,`Eladás · ${moneyText(S.horsePrices[1])}`,()=>doAct('horse_sell',{id}))}
/** Ló egy katonához: végleges döntés, ezért külön rá kell bólintani. */
const canRide=s=>{const r=S.rules.riders[s.class];return !s.horse&&r&&levelOf('stable')>=r};
function giveHorse(id){const h=S.horses.find(x=>+x.id===id),men=homeSoldiers().filter(canRide);openModal(`<div class="modal-pic">${horsePic(h)}</div><h3>${esc(h.name)} gazdája</h3><p class="sub">A ló a katona leszereléséig nála marad, nem vehető el és nem adható el.</p>${men.length?men.map(s=>`<button class="choice" onclick="closeModal();doAct('horse_give',{horse_id:${id},soldier_id:${s.id}})">${bust(s)}<span>${esc(s.name)}<small>${esc(s.unit)} · ${esc(squadName(s.squad))} · ${s.age} éves · ${s.level}. szint</small></span><b>${s.power}</b></button>`).join(''):'<p class="sub">Most nincs itthon olyan katona, aki lovat kaphatna.</p>'}<div class="btnrow"><button onclick="closeModal()">Mégse</button></div>`)}
function openMount(id){const s=S.soldiers.find(x=>+x.id===id),need=S.rules.riders[s.class],list=S.horses.filter(h=>!h.soldier_id&&h.status==='szabad');openModal(`<h3>${esc(s.name)} saját lova</h3><p class="sub">+${S.rules.mounted.dexterity} ügyességet és +${S.rules.mounted.constitution} alkatot kap tőle. A ló a leszereléséig nála marad.</p>${!canRide(s)?`<p class="notice">Ehhez ${need}. szintű istálló kell.</p>`:list.length?list.map(h=>`<button class="choice" onclick="closeModal();doAct('horse_give',{horse_id:${h.id},soldier_id:${id}})">${horsePic(h)}<span>${esc(h.name)}<small>állapota ${h.condition}%</small></span><b>›</b></button>`).join(''):'<p class="sub">Nincs gazdátlan ló itthon.</p>'}<div class="btnrow"><button onclick="closeModal();go('stable')">Istálló</button><button onclick="closeModal()">Mégse</button></div>`)}

// [GYAKORLÓTÉR] Egyéni gyakorlás, újoncképzés, alakulatvezető és orvos kiképzése.
/** Melyik fülhöz melyik zár tartozik, ha nem a saját neve. */
const TRAIN_LOCK={styles:'leader',doctrine:'soldiers'};
let trainingTab='soldiers',traineeId=0,recruitCrew=[],recruitHorse=0;
/** Katonaválasztó, alakulatonként csoportosítva. */
const soldierSelect=(id,list,selected,change='')=>`<select id="${id}" ${change?`onchange="${change}"`:'data-keep'}>${S.squads.map(q=>{const l=list.filter(s=>+s.squad===+q.squad);return l.length?`<optgroup label="${esc(q.name)}">${l.map(s=>`<option value="${s.id}" ${+s.id===selected?'selected':''}>${esc(s.name)} · ${esc(s.unit)} · ${s.level}. szint · harcérték ${s.power}</option>`).join('')}</optgroup>`:''}).join('')}</select>`;
/** A kiválasztott jelölt; alapból az, akinek a képzésére már fizettél. */
let picks={};
const pickOf=(key,kind,list)=>+(list.find(s=>+s.id===picks[key])||list.find(s=>paidFor(`training:${kind}:${s.id}`))||list[0]).id;
function training(){
 const free=homeSoldiers(),R=S.rules,r=S.recruit;if(!free.some(s=>+s.id===traineeId))traineeId=+(free[0]?.id||0);const t=free.find(s=>+s.id===traineeId);
 recruitCrew=recruitCrew.filter(id=>free.some(s=>+s.id===id));for(const s of free)if(recruitCrew.length<2&&!recruitCrew.includes(+s.id))recruitCrew.push(+s.id);
 const steeds=readyHorses();if(!steeds.some(h=>+h.id===recruitHorse))recruitHorse=+(steeds.sort((a,b)=>b.condition-a.condition)[0]?.id||0);
 const none='<p class="notice">Most minden katona foglalt, nincs, aki gyakoroljon.</p>',lowCsp=+S.state.csp<1&&!S.mapAdmin?`<p class="sub">${nextCsp()}</p>`:'';
 const person=(s,label)=>`<div class="trainee"><span class="face">${bust(s)}</span><div><small>${label}</small><b>${esc(s.name)}</b><small>${esc(s.unit)} · ${s.level}. szint · harcérték ${s.power}</small></div></div>`;
 const tabs={doctrine:()=>shut('doctrine')?lockCard('doctrine'):doctrineTab(),
 soldiers:()=>!t?none:`<div class="card trainee-row">${person(t,'Gyakorló katona')}<label class="field">Másik katona${soldierSelect('trainee',free,traineeId,'traineeId=+this.value;training()')}</label></div>
 <div class="grid">${Object.entries(R.drills).map(([id,d])=>{const v=+t[d.stat],cost=Math.max(1,d.cost+Math.floor(v/10)-t.leader-(+S.buildings.find(b=>b.building_key==='training').level>=4)-(S.officers.optio&&S.duties.optio?.until==null?1:0)),wrong=d.role&&d.role!==t.combat_role,max=v>=R.statMax,poor=+S.state.csp<1;return `<div class="card drill ${wrong?'off':''}"><h3>${d.name}</h3><p>${STATS[d.stat]}: <b>${v}</b> → <b class="good">${v+1}</b></p><small>${wrong?(d.role==='melee'?'Csak közelharci katonának':'Csak lövésznek'):max?'Elérte a maximumot':S.mapAdmin?'Admin módban ingyenes':poor?'Nincs elég CSP':+t.leader?'Vezetőként 1 CSP-vel olcsóbb':'10 pontonként eggyel drágul'}</small>${stepButton(`drill:${t.id}:${id}`,cost,'Gyakorlás',`doAct('train_soldier',{id:${t.id},drill:'${id}'})`,wrong||max)}</div>`}).join('')}</div>${lowCsp}`,
 recruit:()=>{const full=S.soldiers.length>=+S.state.soldier_capacity,crew=recruitCrew.map(id=>free.find(s=>+s.id===id)),blocked=crew.length<2||full,men=S.soldiers.filter(s=>['a','b'].some(k=>+s.id===+r['instructor_'+k]));
  if(r.status==='completed')return `<div class="card recruit-done"><h3>Az újonc készen áll</h3><p>A kiképzése befejeződött, és a Helyőrség állományába lép.</p><button class="primary" onclick="doAct('claim_recruit')" ${full?'disabled':''}>Új harcos átvétele</button>${full?'<p class="bad">A laktanya megtelt. Előbb bővítsd az Építőudvarban.</p>':''}</div>`;
  if(r.status==='training'){const total=stamp(r.finish_at)-stamp(r.started_at);return `<div class="card"><h3>Újonc kiképzése folyik: ${esc(r.recruit_role)}</h3>${bar((1-(stamp(r.finish_at)-simNow())/total)*100)}<p>Hátralévő idő: <b>${timer(r.finish_at)}</b></p><div class="trainee-row">${men.map((s,i)=>person(s,`${i+1}. kiképző`)).join('')}</div></div>`}
  const slot=i=>crew[i]?`<div class="card trainee-row">${person(crew[i],`${i+1}. kiképző`)}<label class="field">Másik katona${soldierSelect('recruit_'+i,free.filter(s=>+s.id!==recruitCrew[1-i]),recruitCrew[i],`recruitCrew[${i}]=+this.value;training()`)}</label></div>`:'<div class="card"><p class="sub">Nincs elég szabad kiképző.</p></div>';
  const kind=id=>{const u=R.units[id],need=u.need&&levelOf(u.need[0])<u.need[1]||u.lead>+S.commander.level,poor=!S.mapAdmin&&u.gold&&!paidFor('recruit:'+id)&&+S.state.gold<u.gold,mount=id==='Eques',noHorse=mount&&!steeds.length;return `<div class="card drill ${need?'off':''}"><img class="unit-art" src="${asset(`unit_${u.name.toLowerCase()}.webp`)}" alt=""><h3>${u.icon} ${u.name}</h3><p>${u.text}</p><small>${u.effect} · fő attribútuma: ${u.main}</small>${need?`<div class="message tip"><b>${u.need[1]}. szintű ${u.need[0]==='stable'?'istálló':'Gyakorlótér'}${u.lead?` és ${u.lead}. szintű parancsnok`:''} kell hozzá.</b><p>Most: ${levelOf(u.need[0])}. szint${u.lead?`, a parancsnok ${S.commander.level}. szintű`:''}.</p></div>`:`<small class="${poor?'bad':''}">${S.mapAdmin?'Admin módban ingyenes':`${u.csp} CSP${u.gold?` és ${moneyText(u.gold)} a felszerelésére`:''}`}</small>${mount?noHorse?'<p class="bad">Nincs szabad, kipihent ló az istállóban. Előbb szerezz egyet.</p>':`<label class="field">A lova<select id="recruit_horse" onchange="recruitHorse=+this.value">${steeds.map(h=>`<option value="${h.id}" ${+h.id===recruitHorse?'selected':''}>${esc(h.name)} · ${h.condition}%</option>`).join('')}</select></label>`:''}${stepButton('recruit:'+id,u.csp,'Kiképzés',`doAct('start_recruit_training',{soldier_a:recruitCrew[0],soldier_b:recruitCrew[1],role:'${id}'${mount?',horse_id:recruitHorse':''}})`,blocked||poor||noHorse)}`}</div>`};
  return `<p class="sub">Két kiképző ${levelOf('training')>=6?'egy':'két'} napig foglalkozik az újonccal, addig mást nem csinálhatnak.</p><div class="grid">${slot(0)}${slot(1)}</div><div class="grid">${Object.keys(R.units).map(kind).join('')}</div>${full?'<p class="bad">A laktanya megtelt. Előbb bővítsd az Építőudvarban.</p>':+S.state.csp<1&&!S.mapAdmin?`<p class="sub">Nincs elég CSP. ${nextCsp()}</p>`:''}`},
 styles:()=>stylesTab(),
 school:()=>school()};
 /** Kiképzés: vezetők, tisztek, orvosok, lovászok és tudósok egy lapon. Mindig csak az a rész zárt, amelynek a feltétele hiányzik. */
 function school(){const part=(id,name,lock,body)=>`<section class="school" id="school_${id}"><h3>${shut(lock)?padlock+' ':''}${name}</h3>${!shut(lock)?body():id==='officer'?'<p class="sub">Tisztet csak kiképzett alakulatvezetőből lehet nevelni, ezért vele együtt nyílik meg.</p>':lockCard(lock)}</section>`,parts=[['leader','Alakulatvezetők','leader',leaders],['officer','Tisztek','leader',officerSchool],
  ['doctor','Orvosok','doctor',()=>special('doctor','orvos',S.doctors,'hospital','Kórház','Az orvos a Kórházban szolgál, és gyorsítja a sebesültek felépülését. Szolgálat közben nem harcol, de bármikor felmentheted.')],
  ['groom','Lovászok','stable',()=>levelOf('stable')?special('groom','lovász',S.grooms,'stable','Istálló',`A lovász gondoskodik a lovakról: nélküle csak ${R.grooms.free} ló lehet az istállóban, minden beosztott lovásszal ${R.grooms.each} lóval több. A seregben közben ugyanúgy szolgál, harcol és útra kelhet.`):'<p class="notice">Előbb építsétek fel az istállót. <button class="linkish" onclick="go(\'stable\')">Istálló megnyitása</button></p>'],
  ['scholar','Tudósok','research',()=>levelOf('research')?special('scholar','tudós',S.scholars,'research','Kutatósátor','A tudós a Kutatósátorban szolgál, és az intelligenciájával rövidíti a kutatásokat. Érdemes a legokosabb katonát tanítani. Szolgálat közben nem harcol.'):'<p class="notice">Előbb építsétek fel a Kutatósátrat. <button class="linkish" onclick="go(\'research\')">Kutatósátor megnyitása</button></p>']];
  return `<div class="btnrow school-jump">${parts.map(([id,n,lock])=>`<button class="small" onclick="$('#school_${id}').scrollIntoView({behavior:'smooth',block:'start'})">${shut(lock)?padlock+' ':''}${n}</button>`).join('')}</div>${parts.map(p=>part(...p)).join('')}${+S.state.csp<1&&!S.mapAdmin?`<p class="sub">Nincs elég CSP. ${nextCsp()}</p>`:''}`}
 /** A tisztek betanítása: csak kiképzett alakulatvezető tanulhat, közben nem vezeti az alakulatát. */
 function officerSchool(){const lv=+S.commander.level;return `<p class="sub">Tiszt csak alakulatvezetőből lehet, és minden beosztást külön kell megtanulni. Aki kitanulta, a <button class="linkish" onclick="go('officers')">Tisztikar</button> oldalon nevezheted ki.</p><div class="grid">${Object.entries(R.officers).map(([k,o])=>{const rule=R.trainings[k],able=S.soldiers.filter(s=>hasSkill(s,k)),learn=S.trainings.find(t=>t.kind===k),list=free.filter(s=>+s.leader&&+s.level>=rule.level&&!hasSkill(s,k));
  return `<div class="card drill"><h3>${lv<o.level?padlock+' ':''}${o.name} <small>${esc(o.title)}</small></h3><small>${o.gain}</small>${able.length?`<p class="good">✓ Kitanulta: ${esc(able.map(s=>s.name).join(', '))}</p>`:''}${learn?`${person(S.soldiers.find(s=>+s.id===+learn.soldier_id),'Most tanulja')}<p>Elkészül: <b>${timer(learn.finish_at)}</b> múlva</p>`:lv<o.level?`<p class="forge-lock">${padlock} ${o.level}. szintű parancsnok kell hozzá, most ${lv}. szintű vagy.</p>`:list.length?`<label class="field">Jelölt${soldierSelect('officer_'+k,list,pickOf(k,k,list),`picks['${k}']=+this.value;training()`)}</label><small>${rule.days} napig nem vethető be.</small>${stepButton('training:'+k+':'+pickOf(k,k,list),rule.csp,'Betanítás',`doAct('start_training',{kind:'${k}',soldier_id:${pickOf(k,k,list)}})`)}`:able.length?'':'<p class="sub">Most nincs itthon szabad alakulatvezető.</p>'}</div>`}).join('')}</div>`}
 function leaders(){const rule=R.trainings.leader,full=+S.state.leader_count>=+S.state.leader_limit;return `<p class="sub">Minden alakulatnak egy vezetője lehet, a Helyőrségnek is. Kiképzett vezetők: <b>${S.state.leader_count}/${S.state.leader_limit}</b>. ${full?'Többet új szakasz alapítása után képezhetsz. ':''}<button class="linkish" onclick="leaderInfo()">Miért éri meg vezetőt képezni?</button></p><div class="grid">${[...S.squads].sort((a,b)=>(+a.squad===0)-(+b.squad===0)||a.squad-b.squad).map(q=>{const n=+q.squad,l=leaderOf(q),learning=S.trainings.find(x=>x.kind==='leader'&&S.soldiers.some(s=>+s.id===+x.soldier_id&&+s.squad===n)),list=free.filter(s=>+s.squad===n&&!+s.leader&&+s.level>=rule.level);
  return `<div class="card drill"><h3>${esc(q.name)}</h3>${l?`${person(l,'★ Alakulatvezető')}<p class="good">+${R.leaderXp+orderOf(l).xp}% XP, +${leaderBonus(l)}% támadás az alakulatnak</p><small>Utasítása: ${orderOf(l).name.toLowerCase()} · a laktanyai adatlapján módosíthatod</small>${+l.unspent_points?`<small class="good">${l.unspent_points} elosztható pontja van a Laktanyában</small>`:''}<button onclick="traineeId=${l.id};trainingTab='soldiers';training()" ${l.busy?'disabled':''}>Vezető gyakorlása</button><button onclick="styleLeader=${l.id};trainingTab='styles';training()">Harcmodorai</button>`:learning?`${person(S.soldiers.find(s=>+s.id===+learning.soldier_id),'Vezetőképzésen')}<p>Elkészül: <b>${timer(learning.finish_at)}</b> múlva</p>`:full?'<p class="sub">Van már elég kiképzett vezetőd. Helyezz ide egyet, és átveszi a vezetést.</p>':list.length?`<label class="field">Jelölt${soldierSelect('leader_'+n,list.sort((a,b)=>b.intelligence-a.intelligence),pickOf('leader_'+n,'leader',list),`picks['leader_${n}']=+this.value;training()`)}</label><small>${rule.days} napig nem vethető be.</small>${stepButton('training:leader:'+pickOf('leader_'+n,'leader',list),rule.csp,'Vezető kiképzése',`doAct('start_training',{kind:'leader',soldier_id:${pickOf('leader_'+n,'leader',list)}})`)}`:`<p class="sub">Nincs alkalmas jelölt: itthon lévő, legalább ${rule.level}. szintű katona kell innen: ${esc(q.name)}.</p>`}</div>`}).join('')}</div>`}
 /** Orvos, lovász vagy tudós kiképzése: ugyanaz a lap, más szavakkal. */
 function special(kind,word,have,home,place,about){const rule=R.trainings[kind],list=free.filter(s=>!S.doctors.includes(+s.id)&&!S.grooms.includes(+s.id)&&!S.scholars.includes(+s.id)).sort((a,b)=>kind==='scholar'?b.intelligence-a.intelligence:0),learning=S.trainings.filter(x=>x.kind===kind),docs=S.soldiers.filter(s=>have.includes(+s.id)),pick=list.length?pickOf(kind,kind,list):0,Word=word[0].toUpperCase()+word.slice(1);return `<p class="sub">${about}</p><div class="grid"><div class="card drill"><h3>Új ${word}</h3>${list.length?`<label class="field">Jelölt${soldierSelect(kind+'_pick',list,pick,`picks.${kind}=+this.value;training()`)}</label><small>${rule.days} napos képzés</small>${stepButton(`training:${kind}:${pick}`,rule.csp,Word+' kiképzése',`doAct('start_training',{kind:'${kind}',soldier_id:${pick}})`)}`:none}</div>${learning.map(x=>`<div class="card">${person(S.soldiers.find(s=>+s.id===+x.soldier_id),trainName(kind)+'en')}<p>Elkészül: <b>${timer(x.finish_at)}</b> múlva</p></div>`).join('')}${docs.map(s=>{const post=S.posts.find(p=>+p.soldier_id===+s.id);return `<div class="card">${person(s,'Képzett '+word)}<p class="sub">${post?esc(post.label)+', szolgálatban.':s.busy?dutyText(s):'Szabad, beosztható.'}</p><button onclick="go('${home}')">${place} megnyitása</button></div>`}).join('')}</div>`}
 view('Gyakorlótér',`<div class="panel">${heroArt('training_ground.webp','Gyakorlás és kiképzés','Itt az itthon lévő, egészséges katonák fejlődhetnek. A Kiképzés fülön lesz belőlük vezető, tiszt, orvos, lovász vagy tudós.','',`<div class="hero-extra"><div style="width:auto;flex:1 1 300px"><b>Gyakorlótér · ${S.buildings.find(b=>b.building_key==='training').level}. szint</b>${perkList('training')}</div><div><b>Fejlesztés</b>${upgradeButton('training','',true)}</div></div>`)}<div class="tabs">${[['soldiers','Katonák gyakorlása'],['recruit','Újoncképzés'],['school','Kiképzés'],['styles','Harcmodorok'],['doctrine','Hadi tanítás']].map(([id,n])=>`<button class="${trainingTab===id?'selected':''}" ${shut(TRAIN_LOCK[id]||id)?`data-lock="${TRAIN_LOCK[id]||id}" onclick="lockInfo('${TRAIN_LOCK[id]||id}')">${padlock} `:`onclick="trainingTab='${id}';training()">`}${n}</button>`).join('')}</div>${shut(TRAIN_LOCK[trainingTab]||trainingTab)?lockCard(TRAIN_LOCK[trainingTab]||trainingTab):tabs[trainingTab]()}${back()}</div>`)
}

// [ERDŐ] A felderítőút tíz állomása; a történetek itt írhatók át.
const stories=['A csapat belép a sűrű erdőbe. A napfény alig szűrődik át a lombok között.','Friss rókanyomokat találtok a puha földben. Valami nemrég haladt el előttetek.','Egy kidőlt fatörzs mögött régi tábortűz hamvait fedezitek fel.','A bokrok között keskeny ösvény nyílik. Óvatosan továbbindultok.','Távoli neszezés hallatszik, de mire odaértek, az erdő elcsendesedik.','Egy patakhoz értek; a partján apró állatnyomok vezetnek tovább.','A fák között egy elhagyott vadászkunyhó körvonalai látszanak.','A róka ismét feltűnik, majd egy sziklahasadék felé fut.','A hasadékban régi jelöléseket találtok a köveken. Érdemes lesz megjegyezni őket.','A felderítőcsapat eléri az ösvény végét, és új tapasztalatokkal tér haza.'];
const mountainStories=['A szakasz fáklyát gyújt, és belép a hegy gyomrába vezető járatba.','A falakon régi csákányok nyoma látszik. Valaki már kereste itt az ércet.','A járat kitágul, a léptek visszhangja messzire elhallatszik.','Vízcsepegés hallatszik a sötétből. A köveken óvatosan lehet csak haladni.','Egy beomlott támfa mellett keskeny rés vezet tovább.','Hideg huzat csap meg benneteket: a járat kivezet egy szélfútta párkányra.','A párkányról az egész környék belátható. A távolban füst száll.','Vörösesbarna erek húzódnak a sziklában: vasérc.','Egy régi bányásztanya romjai közt törött mécseseket találtok.','A szakasz a hegy túloldalán ér ki a napfényre, és elindul haza.'];
let forestSquad=-1,forestHorses=[],forestHex='',forestKind='';
const routesAt=h=>S.routes[`${h.q}:${h.r}`]||[],RISK=x=>'⚔'.repeat(x.risk);
function openRoutes(q,r){closeMapMenu();forestHex=`${q}:${r}`;forestKind='';go('forest')}
const findChance=n=>{const f=S.rules.find;return Math.min(f.max,f.foot+(n?f.first+(n-1)*f.more:0))+relicSum('find')+(S.bonus.find||0)};
/** A kiválasztott harcmodor; ami most nem választható, helyette az arcvonal áll. */
let battleStyle='acies';
/** Rajzolt erdei díszlet: három fasor egymás mögött. */
const forestScene=(()=>{const row=(y,h,fill,n,shift)=>{let d='';for(let i=0;i<n;i++){const x=(i*1200/n+shift)%1240-20,k=h*(.75+((i*37)%50)/100),w=k*.34;d+=`M${x-w} ${y}L${x-w*.45} ${y-k*.45}L${x-w*.72} ${y-k*.42}L${x} ${y-k}L${x+w*.72} ${y-k*.42}L${x+w*.45} ${y-k*.45}L${x+w} ${y}Z`}return `<path d="${d}" fill="${fill}"/><rect y="${y-1}" width="1200" height="200" fill="${fill}"/>`};
 return `<svg class="scene-art" viewBox="0 0 1200 260" preserveAspectRatio="xMidYMax slice" aria-hidden="true"><defs><linearGradient id="dusk" x2="0" y2="1"><stop stop-color="#25404a"/><stop offset=".55" stop-color="#6d7f63"/><stop offset="1" stop-color="#d0a765"/></linearGradient></defs><rect width="1200" height="260" fill="url(#dusk)"/><circle cx="850" cy="118" r="40" fill="#ffe3a0" opacity=".65"/>${row(180,120,'#3d5a4c',34,0)}${row(212,150,'#27443a',24,17)}${row(246,185,'#152b26',15,40)}<path d="M520 260Q600 215 575 190Q640 205 700 260Z" fill="#a88451" opacity=".75"/></svg>`})();
const ANIMAL_PICS={wolf:'animal_wolf.png',boar:'animal_boar.png',fox:'animal_fox.png',rabbit:'animal_rabbit.png',goblin:'foe_goblin.webp',goblin_thief:'foe_goblin_thief.webp',goblin_guard:'foe_goblin_guard.webp',goblin_king:'foe_goblin_king.webp',orc:'foe_orc.webp'};
let forestAlly=0;
function forest(){
 const mountain=(S.journey.status==='active'||S.encounters.length?S.journey.place:(S.routes[forestHex]||Object.values(S.routes)[0]||[])[0]?.place)==='mountain',tale=mountain?mountainStories:stories,art=mountain?`<img class="scene-art" src="${asset('scene_mountain.svg')}" alt="">`:forestScene;
 const j=S.journey,R=S.route,total=+R?.csp||10,step=Math.max(0,Math.min(total,+j.step||0)),atEnd=step>=total,active=j.status==='active',enc=S.encounters,b=S.battle,noCsp=+S.state.csp<1;
 const crew=S.soldiers.filter(s=>missionOf(s.id)?.mission_type==='forest_journey'),ready=readySquads(),horses=readyHorses();
 if(!ready.some(q=>+q.squad===forestSquad))forestSquad=+(ready[0]?.squad??-1);const going=squadMen(forestSquad),own=ownHorses(going),limit=horseRoom(going);forestHorses=forestHorses.filter(id=>horses.some(h=>+h.id===id)).slice(0,limit);if(!b?.styles[battleStyle]||b.styles[battleStyle].blocked)battleStyle='acies';const st=b?.styles[battleStyle];
 const scene=inner=>`<div class="scene">${art}<div class="scene-text">${inner}</div></div>`;
 const places=Object.entries(S.routes);if(!S.routes[forestHex])forestHex=places[0]?.[0]||'';const list=S.routes[forestHex]||[];if(!list.some(x=>x.kind===forestKind&&!x.wait))forestKind=list.find(x=>!x.wait)?.kind||'';const chosen=mountain&&shut('mountain')?null:list.find(x=>x.kind===forestKind);
 const place=k=>{const [q,r]=k.split(':');return hexName(S.mapCells.find(c=>+c.q===+q&&+c.r===+r)||{place_name:'Erdő'})};
 const depart=()=>!places.length?'<p class="notice">Még nem ismertek egyetlen erdőt sem. Küldj szakaszt felderíteni a térképen.</p>':`<div class="title-row"><div><div class="eyebrow">${mountain?'HEGYI':'ERDEI'} ÖSVÉNYEK</div><h2>${place(forestHex)}</h2></div>${places.length>1?`<label class="field">Másik hely<select onchange="forestHex=this.value;forestKind='';forest()">${places.map(([k,v])=>`<option value="${k}" ${k===forestHex?'selected':''}>${place(k)} (${v.length} ösvény)</option>`).join('')}</select></label>`:''}</div><p class="sub">Minden állomás 1 CSP. A jutalom az ösvény végén jár, útközben is találhattok ezt-azt. ${mountain?'Mindhárom hegyi út végét szörnyek őrzik.':'A két hosszabb ösvény végét falka őrzi.'} <button class="linkish" onclick="supplyInfo()">Mi az ellátás?</button></p>${mountain&&shut('mountain')?lockCard('mountain'):''}${tripReasons()}
 <h3 class="step-title"><i>1</i>Válassz ösvényt</h3>${mountain?'<p class="sub">A hegyben goblinok és orkok laknak. Fajtánként legalább két és félszer olyan erősek, mint egy átlagos erdei állat, cserébe háromszor annyi tapasztalat és több pénz jár. A lovasroham itt nem használható.</p>':`<p class="sub"><b>${S.season.name} van.</b> ${S.rules.routeSeasons[S.season.key].text} <button class="linkish" onclick="openSeason()">Évszakok</button></p>`}<div class="route-grid">${list.map(routeCard).join('')}</div>
 ${ready.length?`<h3 class="step-title"><i>2</i>Válassz szakaszt</h3><div class="pick-grid">${ready.map(q=>squadPick(q,+q.squad===forestSquad,`forestSquad=${+q.squad};forest()`)).join('')}</div>
 ${shut('stable')?'':`<h3 class="step-title"><i>3</i>Visztek málhás lovat?</h3><p class="sub">${own?`A katonáitok saját lova (${own}) magától megy. `:''}Két katonára egy ló jut, most legfeljebb ${limit} mehet${own?' még':''}. Lelet esélye állomásonként: <b>${findChance(own+forestHorses.length)}%</b> (gyalog ${findChance(0)}%). Az út minden lovat 15%-kal fáraszt.</p><div class="pick-grid">${horses.map(h=>{const on=forestHorses.includes(+h.id);return `<button class="pick horse ${on?'picked':''}" aria-pressed="${on}" ${limit?'':'disabled'} onclick="forestHorses=toggleIn(forestHorses,${h.id},${limit});forest()"><span class="pick-icon">${horsePic(h)}</span><span><b>${esc(h.name)}</b><small>Állapota ${h.condition}% · ${on?'veletek tart':'itthon marad'}</small></span></button>`}).join('')||'<p class="sub">Most nincs útra kész málhás lovad.</p>'}</div>`}
 ${chosen?.kind==='long'&&allies().length?`<h3 class="step-title"><i>${shut('stable')?3:4}</i>Hívtok valakit?</h3><p class="sub">Egy jó szomszéd harcosai végig veletek harcolnak. A pénz ${Math.round(S.rules.joint.theirs*100)}%-át viszik, és +${S.rules.joint.relation} a kapcsolat, ha végigértek.</p><div class="pick-grid"><button class="pick ${forestAlly?'':'picked'}" aria-pressed="${!forestAlly}" onclick="forestAlly=0;forest()"><span><b>Egyedül megyünk</b></span></button>${allies().slice(0,5).map(n=>`<button class="pick ${forestAlly===n.id?'picked':''}" aria-pressed="${forestAlly===n.id}" onclick="forestAlly=${n.id};forest()"><span><b>${esc(n.name)}</b><small>${n.trip} harcos · +${n.score} kapcsolat</small></span></button>`).join('')}</div>`:''}
 <div class="depart"><div><small>Indul</small><b>${esc(squadName(forestSquad))}</b> · ${chosen?esc(chosen.name):'nincs szabad ösvény'} · ${forestHorses.length?`${esc(horses.filter(h=>forestHorses.includes(+h.id)).map(h=>h.name).join(', '))}`:own?'aki tud, a saját lován':'gyalogosan'}</div><button class="primary big" onclick="doAct('journey_start',{squad:forestSquad,horses:forestHorses.join(','),q:forestHex.split(':')[0],r:forestHex.split(':')[1],route:forestKind,ally:${chosen?.kind==='long'&&allies().some(n=>n.id===forestAlly)?forestAlly:0}})" ${noCsp||!chosen?'disabled':''}>Indulás</button></div>${noCsp?`<p class="sub">Elfogyott a CSP. ${nextCsp()}</p>`:''}`:'<p class="notice">Most nincs olyan szakasz, amelyben négy bevethető katona van itthon.</p>'}`;
 const guards=u=>`<span title="Védelem közelharc ellen">⚔ ${u.defense}</span> · <span title="Védelem lövés ellen">➶ ${u.guard}</span> védelem`;
 const weak=u=>u.guard-u.defense>=2?'<em class="weak">⚔ közelharccal sebezhetőbb</em>':u.defense-u.guard>=2?'<em class="weak">➶ lőni érdemesebb</em>':'';
 const fighter=u=>`<div class="fighter"><b>${esc(u.name)} <span class="crit" title="Kritikus találat esélye: másfélszeres sebzés">✸ ${dec(u.crit)}%</span>${u.block?` <span class="crit" title="Ekkora eséllyel véd ki egy csapást">⛨ ${dec(u.block)}%</span>`:''}</b><small>${esc(u.unit)} · ${u.hp} életerő · ${u.ranged?'➶':'⚔'} ${u.attack} támadás · ${guards(u)} · ${dec(u.speed)} gyors.</small></div>`;
 const foe=u=>`<div class="fighter" title="${esc(foeTip(u.slug))}"><img src="${asset(ANIMAL_PICS[u.slug]||'animal_wolf.png')}" alt=""><b>${esc(u.name)}</b>${bar(u.hp/u.max*100,u.hp<u.max/2)}<small>${u.hp}/${u.max} életerő<br>${u.attack} támadás<br>${guards(u)}</small>${artLine(u.slug)}${weak(u)}</div>`;
 const packs=Object.entries(enc.reduce((a,e)=>(a[e.animal_name]=(a[e.animal_name]||0)+1,a),{})).map(([n,k])=>(k>1?k+' ':'')+esc(n.toLowerCase())).join(', ').replace(/, ([^,]*)$/,' és $1'),again=enc.some(e=>+e.life<1),price=again?S.rules.clashAgain:0;
 const meeting=()=>`<div class="encounter"><div class="eyebrow">${again?'SEBESÜLTEN IS KITARTANAK':atEnd?'AZ ÖSVÉNY VÉGÉT ŐRZIK':'TALÁLKOZÁS AZ ÖSVÉNYEN'}</div><h2>${packs[0].toUpperCase()+packs.slice(1)} állja el az utat!</h2>
 <div class="versus"><div class="side"><h3>${esc(squadName(j.squad))}</h3><p class="sub">${b.team.length} harcos · összesen ${b.team.reduce((a,u)=>a+u.hp,0)} életerő<br>⚔ ${b.team.filter(u=>!u.ranged).length} közelharcos · ➶ ${b.team.filter(u=>u.ranged).length} lövész<br><b class="crit">✸ ${Math.round(b.team.reduce((a,u)=>a+u.crit,0)/Math.max(1,b.team.length))}%</b> átlagos kritikus találat${b.leader?`<br>Vezető: <b class="good">${esc(b.leader)}</b>`:''}</p><details><summary>Katonák adatai</summary>${b.team.map(fighter).join('')}</details></div><div class="vs">VS</div><div class="side foes">${b.enemy.map(foe).join('')}</div></div>
 ${fieldNote(b.field)}<h3 style="margin-top:16px">Harcmodor</h3><div class="tactics">${Object.entries(S.rules.styles).map(([k,x])=>{const o=b.styles[k],on=k===battleStyle,gain=x.tiers[Math.max(1,o.tier)]?.gain;return `<button class="tactic ${on?'on':''}" aria-pressed="${on}" onclick="battleStyle='${k}';forest()" ${o.blocked?'disabled':''}><b>${o.blocked&&!o.tier?padlock+' ':on?'✓ ':''}${x.title}${o.tier&&gain?` <i class="tier">${ROMAN[o.tier]}. fokozat</i>`:''}</b><em>${x.name}</em><small>${x.text}</small>${o.fit?.text?`<small class="${o.fit.score>0?'fit-good':'fit-bad'}">${o.fit.score>0?'▲':'▼'} ${o.fit.text}</small>`:`<small class="fit">Mikor jó? ${x.best}</small>`}${gain?`<small class="gain">${gain}</small>`:''}${o.blocked?`<small class="bad">${o.blocked}</small>`:`<span class="odds">${bar(o.chance,o.chance<50)}<b class="${o.chance<50?'bad':'good'}">${o.chance}%</b></span><small>Sebesülés esélye: <b class="${o.hurt>12?'bad':o.hurt>6?'':'good'}">${o.hurt}%</b> katonánként</small>`}</button>`}).join('')}</div>
 <div class="odds"><span>Győzelmi esély</span>${bar(st.chance,st.chance<50)}<b class="${st.chance<50?'bad':'good'}">${st.chance}%</b></div><p class="sub">Egy összecsapás ${S.rules.clashRounds} kör. Várhatóan ${String(st.expected_down).replace('.',',')} katona esik el, mindenkit ${st.hurt}% eséllyel visznek kórházba, és az ellenségnek ${st.expected_left}% életereje marad. Amit sebet ejtetek, az megmarad: legyengülve újra megtámadhatjátok őket.${atEnd?' <b>Ha kikerülitek őket, csak a pénz fele jár, lelet nem.</b>':''}</p>
 <div class="encounter-actions"><button class="danger big" onclick="fight()" ${price&&noCsp?'disabled':''}>⚔ ${again?'Újabb roham':'Támadás'}<small>${price?price+' CSP':'ingyen'}</small></button><button class="big" onclick="doAct('journey_evade')" ${b.evade_cost&&noCsp?'disabled':''}>Kitérés<small>${b.evade_cost?'1 CSP':'ingyen, van köteletek'}</small></button><button onclick="turnBack()">Hazatérés</button><button onclick="battleRules()">Hogyan dől el?</button></div></div>`;
 const trip=()=>`${scene(`<div class="eyebrow">${step}/${total}. ÁLLOMÁS · ${esc(squadName(j.squad)).toUpperCase()}</div><h2>${esc(R?.name||'')}</h2><p>${atEnd&&!enc.length?'Az ösvény vége szabad. Vegyétek át a jutalmat, és irány haza.':step?tale[Math.min(9,Math.floor((step-1)*10/total))]:mountain?'A szakasz a hegy bejáratánál várja a parancsot.':'A szakasz az erdő szélén várja a parancsot.'}</p>`)}<div class="trail" role="img" aria-label="${step} állomás, összesen ${total}" style="--n:${total}">${Array.from({length:total},(_,i)=>`<i class="${i<step?'done':''}"></i>`).join('')}</div>${enc.length?'':journeyMoment(noCsp)}
 <p class="sub">${crew.length} katona${S.journeyAlly?` és ${S.journeyAlly.men} harcos innen: ${esc(S.journeyAlly.name)}`:''} van úton${S.journeyHorses.length?` · ♞ ${esc(S.horses.filter(h=>S.journeyHorses.includes(+h.id)).map(h=>h.name).join(', '))}`:''} · harcérték ${crew.reduce((a,s)=>a+s.power,0)}</p>
 ${enc.length&&b?meeting():`<div class="btnrow"><button class="${atEnd?'claim':'primary'} big" onclick="stepOn()" ${noCsp&&!atEnd?'disabled':''}>${atEnd?'Jutalom átvétele':`${S.journeyEvent?.dig?'Otthagyjuk, tovább':'Következő állomás'} · 1 CSP`}</button>${atEnd?'':`<button onclick="turnBack()">Visszafordulás</button>`}</div>`}${noCsp&&!atEnd?`<p class="sub">Elfogyott a CSP. ${nextCsp()}</p>`:''}`;
 view(mountain?'Hegy · felderítőút':'Erdő · felderítőút',`<div class="panel forest-panel">${active||enc.length?trip():depart()}<div class="back"><button onclick="go('map2')">← Vissza a térképre</button></div></div>`)
}
/** Egy szakasz választókártyája; az erdőnél és a hadjáratnál ugyanez látszik. */
function squadPick(q,on,action){const n=+q.squad,men=homeSoldiers().filter(s=>+s.squad===n),l=leaderOf(q),ranged=men.filter(s=>s.combat_role==='ranged').length;return `<button class="pick ${on?'picked':''}" aria-pressed="${on}" onclick="${action}"><span class="pick-top"><b>${esc(q.name)}</b><em>${squadPower(n)}<small>harcérték</small></em></span><span class="soldier-dots" aria-hidden="true">${men.map(s=>`<i class="${s.combat_role}">${unitIcon(s)}</i>`).join('')}</span><small>${men.length-ranged} közelharcos · ${ranged} lövész${men.some(s=>s.horse)?` · ${men.filter(s=>s.horse).length} saját lóval`:''}${l&&!l.busy?` · vezeti ${esc(l.name)}`:''}${+q.wounded_count?` · ${q.wounded_count} sebesült itthon marad`:''}</small></button>`}
/** Egy ösvény kártyája: kié a terep, mennyibe kerül, mekkora a veszély és mi jár a végén. */
function routeCard(x){const i=itemBySlug(x.item),on=x.kind===forestKind;return `<button class="route ${x.place} ${on?'picked':''}" aria-pressed="${on}" onclick="forestKind='${x.kind}';forest()" ${x.wait?'disabled':''}><span class="route-name">${esc(x.name)}</span><span class="route-art"><img src="${asset(ANIMAL_PICS[x.animal])}" alt=""></span><span class="route-body"><span>${esc(x.text)}</span><span class="route-line"><span>Veszély: <b>${x.label}</b></span><span class="risk" aria-hidden="true">${RISK(x)}<i>${'⚔'.repeat(3-x.risk)}</i></span></span><span class="route-pay"><span>${COIN} ${moneyRange(x.gold)}</span><span>+${x.place==='mountain'?x.xp:dec(x.xp*S.rules.fight.forestXp)} XP fejenként</span><span>★ ${x.lead} parancsnoki XP</span><span>${supplyText(x)}</span></span><span class="route-prize"><img src="${asset(i.image)}" alt=""><span><b>${x.prize}%</b> eséllyel: ${x.item_qty>1?x.item_qty+' ':''}${esc(i.name)}</span></span><span class="route-prize"><img src="${asset(itemBySlug('iron_ore').image)}" alt=""><img src="${asset(itemBySlug('coal').image)}" alt=""><span><b>${S.rules.smith.ores[x.kind].chance}%</b> eséllyel: 1–2 vasérc ${x.kind==='long'?'és':'vagy'} faszén</span></span><span class="route-prize rare"><i aria-hidden="true">✦</i><span><b>${S.rules.smith.gearChance}%</b> eséllyel: új, erősebb felszerelés</span></span><span class="route-prize"><img src="${asset(itemBySlug('supplies').image)}" alt=""><span><b>${x.supplies}%</b> eséllyel: 1 láda ellátmány</span></span><small>${x.advice}</small></span><span class="route-foot">${x.wait?`${x.wait} nap múlva járható újra`:`${x.csp} CSP${on?' · kiválasztva':''}`}</span></button>`}
async function stepOn(){const r=await doAct('journey_step'),w=r?.reward;if(!w)return;
 openModal(`<div class="unlock"><div class="eyebrow">AZ ÖSVÉNY VÉGÉN</div><h2>${esc(w.name)}: végigjártátok!</h2><div class="route-pay" style="justify-content:center;margin:12px 0"><span>${COIN} ${money(w.gold,'+')}</span><span>+${w.xp} XP fejenként</span><span>★ +${w.lead} parancsnoki XP</span></div>${w.item?`<div class="route-prize" style="justify-content:center"><img src="${asset(w.item.image)}" alt=""><b>${w.lost?`${esc(w.item.name)}: nem fért be a raktárba, ott maradt.`:`Különleges lelet: ${w.item.qty>1?w.item.qty+' ':''}${esc(w.item.name)}`}</b></div>`:w.gear?'':`<p class="sub">${w.evaded?'Az őröket kikerültétek, ezért csak a pénz fele jutott nektek.':'Különleges leletre most nem bukkantatok.'}</p>`}${(w.ores||[]).map(o=>`<div class="route-prize" style="justify-content:center;margin-top:6px"><img src="${asset(o.image)}" alt=""><b>${o.got?`+${o.got} ${esc(o.name)}`:`${esc(o.name)}: nem fért be a raktárba.`}</b></div>`).join('')}${w.plan?`<div class="route-prize" style="justify-content:center;margin-top:6px"><span class="page-ic" aria-hidden="true"></span><b>Tervlap: ${esc(w.plan.name)} (${w.plan.have}/${w.plan.pages})</b></div>`:''}${w.gear?`<div class="route-prize rare" style="justify-content:center;margin-top:6px"><img src="${asset(w.gear.image)}" alt=""><b>Ritka lelet: ${esc(w.gear.name)}! Már a raktárban van.</b></div>`:''}${w.ally?`<p class="sub">${esc(w.ally.name)} harcosai is megkapták a részüket: ${moneyText(w.ally.gold)}. Kapcsolat: <b class="good">+${w.ally.relation}</b>.</p>`:''}${w.leveled?`<p class="good">Szintet lépett: ${w.leveled} katona.</p>`:''}</div><div class="btnrow"><button class="primary" onclick="closeModal()">Rendben</button><button onclick="closeModal();go('map2')">Térkép</button></div>`)}
/** Az állomás története: lelet, levél, ásás vagy csendes pillanat. */
function journeyMoment(noCsp){const e=S.journeyEvent;if(!e?.title)return '';const label={find:'LELET',letter:'LEVÉL',dig:'DÖNTÉS',quiet:'ÚTKÖZBEN'}[e.kind];
 return `<div class="moment ${e.kind}"><div class="eyebrow">${label}</div><h3>${esc(e.title)}</h3><p>${esc(e.text)}</p>${e.news?`<blockquote><b>${esc(e.news.title)}</b><br>${esc(e.news.text)}</blockquote>${e.news.q!=null?`<button class="small" onclick="showHex(${e.news.q},${e.news.r})">Mutasd a térképen</button>`:''}`:''}${e.gain?`<p class="gain">${esc(e.gain)}</p>`:''}${e.dig?`<button class="claim" onclick="doAct('journey_dig')" ${noCsp?'disabled':''}>Kiássuk · ${S.rules.digCsp} CSP</button>`:''}</div>`}
async function fight(){const r=await doAct('forest_fight',{style:battleStyle});if(r?.report)battleReport(r.report)}
/** Az ellenfél harci tudása: fegyver, vért és képesség. */
const foeTip=slug=>{const a=S.rules.fight.arts[slug];if(!a)return '';const t=S.rules.fight.tricks[a[2]];return `Fegyvere ${S.rules.fight.damage[a[0]].name}. Vértje: ${S.rules.fight.armor[a[1]].name}. Képessége: ${t.name}. ${t.text}`};
const artLine=slug=>{const a=S.rules.fight.arts[slug];return a?`<small class="arts">${S.rules.fight.damage[a[0]].icon} ${S.rules.fight.damage[a[0]].name} · ${S.rules.fight.armor[a[1]].name}<br>★ ${S.rules.fight.tricks[a[2]].name}</small>`:''};
const deedsTable=list=>`<h3>Ki mennyit harcolt?</h3><table class="deeds"><thead><tr><th>Katona</th><th>Sebzés</th><th>Kritikus</th><th>Legyőzött</th><th>Elviselt</th><th>XP</th></tr></thead><tbody>${list.map(f=>`<tr><td>${esc(f.name)}</td><td>${f.damage}</td><td>${f.crits?`<b class="crit">✸ ${f.crits}</b>`:'–'}</td><td>${f.kills||'–'}</td><td>${f.taken||'–'}${f.blocks?` <small title="Kivédett csapások">⛨ ${f.blocks}</small>`:''}</td><td>${f.id<0?'–':'+'+f.xp}</td></tr>`).join('')}</tbody></table>`;
const roundsList=(rounds,us,them)=>`<h3>A csata menete</h3>${rounds.map((x,i)=>`<details ${i===0?'open':''}><summary>${esc(x.title)}${x.skills?.length?`<em class="duel">★ ${esc(x.skills.join(' · '))}</em>`:''}<span>${us} ${x.team}% · ${them} ${x.beasts}%</span></summary><ul>${x.lines.map(l=>`<li>${esc(l)}</li>`).join('')}</ul></details>`).join('')}`;
function battleReport(r){openModal(`<div class="battle-report ${r.win?'win':'loss'}"><div class="eyebrow">CSATAJELENTÉS</div><h2>${r.win?'Győzelem!':r.broke?'A sor felbomlott':'Az ellenség kitartott'}</h2><p>${esc(r.enemies.join(', '))} ellen, ${r.rounds.filter(x=>/kör$/.test(x.title)).length} körben${r.style?`, harcmodor: ${S.rules.styles[r.style].title.toLowerCase()}`:''}.</p>
 <div class="status-list"><div><span>Tapasztalat a szakasznak</span><b class="good">${r.xp} XP, harci érdem szerint</b></div>${r.army?`<div><span>Hadsereg-tapasztalat</span><b class="good">+${r.army}</b></div>`:''}${r.morale?`<div><span>Morál</span><b class="bad">${r.morale}</b></div>`:''}${r.leveled?`<div><span>Szintet lépett</span><b class="good">${r.leveled} katona</b></div>`:''}<div><span>Kórházba került</span><b class="${r.wounded.length?'bad':'good'}">${r.wounded.map(w=>`${esc(w.name)} (${w.serious?'súlyos':'könnyű'})`).join(', ')||'senki'}</b></div>${r.bruised.length?`<div><span>Elesett, de talpra állt</span><b>${esc(r.bruised.join(', '))}</b></div>`:''}</div>
${r.win?'':` <h3>Az ellenség állapota</h3>${r.beasts.map(x=>`<div class="odds"><span>${esc(x.name)}</span>${bar(x.left/x.max*100,x.left<x.max/2)}<b>${x.left?`${x.left}/${x.max}`:'legyőzve'}</b></div>`).join('')}`}
 <p class="sub">${r.journey_over?'Nem maradt harcképes katona, a felderítőút véget ért.':r.win?'Az ösvény szabad, mehettek tovább.':'Az ellenség sebzetten maradt az ösvényen. Újra megtámadhatjátok, kikerülhetitek őket, vagy hazatérhettek.'}</p>
 ${deedsTable(r.fighters)}${roundsList(r.rounds,'szakasz','ellenség')}<div class="btnrow"><button class="primary" onclick="closeModal()">Tovább</button>${r.wounded.length?`<button onclick="closeModal();go('hospital')">Kórház</button>`:''}</div></div>`)}
function battleRules(){const F=S.rules.fight,pc=n=>Math.round(n*100)+'%';openModal(`<h3>Hogyan dől el a csata?</h3>
 <h4>1. Harcmodor</h4><p class="sub">A csata előtt választod ki. Mindegyik más ellenség ellen jó: a kártyán ▲ jelzi, ha most illik, és ▼, ha most hátrány. A lakattal jelölteket a szakasz vezetője még nem ismeri, a Gyakorlótéren tanulhatja meg.</p>
 <h4>A hely és a messzeség</h4><p class="sub">Hegyi járatban csak <b>${S.rules.army.width.mountain+(S.bonus.width||0)}</b> közelharcos és ${Math.ceil((S.rules.army.width.mountain+(S.bonus.width||0))/2)} lövész fér előre. A többi tartalék: ha elöl valaki elesik, pihenten lép a helyére. Jó szakaszmintával és közeli raktárral erősebbek vagytok.</p>
  <h4>2. Képességek</h4><p class="sub">A csata magától zajlik. Minden harcmodornak és minden ellenfélnek van egy saját képessége. A ${F.special.from}. körtől körönként ${F.special.chance}% eséllyel vetik be, utána ${F.special.rest} kört várniuk kell. A jelentésben ★ jelzi. A fegyelmezett sor miatt a katonáitok ${Math.round((F.discipline[0]-1)*100)}%-kal többet, az ellenfelek ${Math.round((1-F.discipline[1])*100)}%-kal kevesebbet sebeznek.</p>
 <h4>3. Ki üt előbb?</h4><p class="sub">Az ügyesség, a fegyver és a vért súlya és egy kis szerencse. A tőr, a szúrókard és a tunika gyorsít, a kalapács, a csatabárd és a lemezvért lassít.</p>
 <h4>4. Találat</h4><p class="sub">Alapból 70%, a gyorsaságok különbsége pontonként 2%-kal módosítja. A pajzs kivédheti az ütést. A kritikus találat másfélszeres.</p>
 <h4>5. Fegyver és vért</h4><p class="sub">Ennyit ér a célpont védelme az egyes fegyverek ellen. Minél kisebb a szám, annál jobb fegyvert választottál.</p>
 <table class="deeds vs-table"><thead><tr><th>Vért</th>${Object.values(F.damage).map(d=>`<th>${d.icon} ${d.name}</th>`).join('')}</tr></thead><tbody>${Object.values(F.armor).map(a=>`<tr><td>${a.name}</td>${Object.keys(F.damage).map(k=>`<td class="${a[k]<.95?'good':a[k]>1.1?'bad':''}">${pc(a[k])}</td>`).join('')}</tr>`).join('')}</tbody></table>
 <p class="sub">Vágó: kard, bárd, kés. Szúró: gladius, tőr, szúrókard, íj. Zúzó: buzogány, kalapács, bot, parittya. A sebzésből a védelem fele jön le, de a támadás ötöde mindig átüt.</p>
 <h4>6. Állapothatások</h4><ul class="rules-list">${Object.values(F.effects).map(e=>`<li><b>${e.icon} ${e.name}:</b> ${e.text}.</li>`).join('')}</ul><p class="sub">A vágó fegyver vérzést, a zúzó kábulatot okozhat.</p>
 <h4>7. Vége</h4><ul class="rules-list"><li>Egy összecsapás ${S.rules.clashRounds} kör. Győztök, ha minden ellenfél elesett.</li><li>A sor felbomlik, ha a szakasz fele elesett; vezetővel csak kétharmadnál. Ilyenkor minden elesett kórházba kerül, különben nagyjából a felük. Senki sem hal meg.</li><li>Az ellenség sebei megmaradnak. Az újabb roham ${S.rules.clashAgain} CSP.</li><li>A közös XP-ből az kap többet, aki többet sebzett, több ellenfelet győzött le és több ütést állt ki.</li></ul>
 <p class="sub">A kiírt esély sok próbacsata eredménye.</p><div class="btnrow"><button onclick="closeModal()">Rendben</button></div>`)}

// [DIPLOMÁCIA] Helyőrségek, adatlapjuk, kérések, szerződések, kölcsönök.
const relationName=s=>s>=50?'Baráti':s>=15?'Jó':s>-15?'Semleges':s>-50?'Feszült':'Ellenséges';
let diploTab='garrisons';
function openNews(){diploTab='news';go('diplomacy')}
const hasTreaty=(id,kind)=>S.treaties.some(t=>+t.relation_id===+id&&t.kind===kind);
const initials=n=>esc(n.split(/\s+/).map(w=>w[0]).slice(0,2).join(''));
const WHAT={supplies:'láda ellátmány',log:'farönk',brushwood:'rőzse',soldiers:'katona',rope:'kötél',iron_ore:'vasérc',coal:'faszén',backpack:'hátizsák',gem:'ametiszt',ruby:'rubin'};
function requestCard(x){
 const men=x.kind==='soldiers',have=men?roadSoldiers().length:+itemBySlug(x.kind).qty,ok=have>=+x.qty;
 if(x.status==='working')return `<div class="request"><div><b>${esc(x.name)}</b><small>${x.qty} katonád náluk szolgál. Hazaérnek: ${timer(x.return_at)} múlva.</small></div><span class="pill ok">folyamatban</span></div>`;
 return `<div class="request open"><div><b>${esc(x.name)}: ${x.qty} ${WHAT[x.kind]}</b><p>„${esc((l=>l[x.id%l.length])(S.rules.requests[x.kind].texts))}”</p><small>Jutalom: ${COIN} <b class="good">${moneyText(x.gold)}, +${x.relation} kapcsolat</b>, hírnév${men?` · ${S.rules.aidDays} napra mennek el`:''} · Határidő: ${timer(x.deadline_at)} · ${men?'itthon':'raktárban'}: <span class="${ok?'':'bad'}">${have}</span></small></div><div class="btnrow"><button class="primary" onclick="${men?`pickAid(${x.id})`:`doAct('request_fulfil',{id:${x.id}})`}" ${ok?'':'disabled'}>${men?'Katonák kijelölése':'Elküldjük'}</button><button onclick="doAct('request_decline',{id:${x.id}})">Elutasítás</button></div></div>`
}
let aidCrew=[];
function pickAid(id,keep){
 const x=S.requests.find(r=>+r.id===id);if(!keep)aidCrew=[];const n=+x.qty;
 openModal(`<h3>${n} katona ide: ${esc(x.name)}</h3><p class="sub">${S.rules.aidDays} napig lesznek távol. Kijelölve: <b>${aidCrew.length}/${n}</b></p><div class="aid-list">${roadSoldiers().map(s=>`<button class="choice ${aidCrew.includes(+s.id)?'picked':''}" aria-pressed="${aidCrew.includes(+s.id)}" onclick="aidCrew=toggleIn(aidCrew,${s.id},${n});pickAid(${id},1)"><span>${esc(s.name)}<small>${esc(squadName(s.squad))} · ${s.level}. szint</small></span><b>${aidCrew.includes(+s.id)?'✓':s.power}</b></button>`).join('')}</div><div class="btnrow"><button class="primary" onclick="closeModal();doAct('request_fulfil',{id:${id},soldiers:aidCrew.join(',')})" ${aidCrew.length===n?'':'disabled'}>Indulás</button><button onclick="closeModal()">Mégse</button></div>`)
}
let townPick=0,townGroup='relation',townFind='';
/** Egy sor a táblán: a városok viszony vagy provincia szerint csoportosítva. */
const TOWN_ROWS=[['ally','Szövetségesek','friend','érvényes szerződéssel'],['good','Jó viszony','friend','+15 kapcsolattól'],['calm','Semlegesek','calm','−15 és +15 között'],['foe','Feszült viszony','foe','−15 alatt']];
const townRow=r=>S.treaties.some(t=>+t.relation_id===+r.id)?'ally':+r.score>=15?'good':+r.score>-15?'calm':'foe';
const townMail=r=>S.requests.some(x=>x.status==='open'&&x.name===r.name)||S.diplomacyMessages.some(m=>+m.relation_id===+r.id&&m.kind==='loan'&&m.status==='new');
function pickTown(id){townPick=townPick===id?0:id;diplomacy();if(townPick)$('.army-pick')?.scrollIntoView({block:'nearest',behavior:'smooth'})}
function townTile(r){
 const s=+r.score,mine=S.treaties.filter(t=>+t.relation_id===+r.id),loan=S.loans.some(l=>l.name===r.name);
 return `<button class="man town ${+r.id===townPick?'sel':''}" aria-pressed="${+r.id===townPick}" onclick="pickTown(${r.id})" title="${esc(r.name)} · ${placeKind(r)[0]} · ${relationName(s)} (${s>0?'+':''}${s}) · ${esc(r.commander_name)}">${r.kind==='fort'?`<img src="${asset(FORTS[fortKind(r.q,r.r)])}" alt="">`:'<svg viewBox="0 0 48 40" aria-hidden="true"><use href="#i-city"/></svg>'}<em class="${s<0?'minus':''}">${s>0?'+':''}${s}</em>${mine.length?`<i title="Érvényes szerződések: ${mine.length}">${'✓'.repeat(mine.length)}</i>`:''}${loan?'<u>tartozás</u>':''}${townMail(r)?'<s title="Válaszra vár">!</s>':''}<b>${esc(r.name)}</b></button>`
}
/** A tábla sorai a keresés és a csoportosítás szerint. */
function townBoard(){
 const list=S.relations.filter(r=>(r.name+' '+r.commander_name+' '+(r.modern_name||'')).toLowerCase().includes(townFind.toLowerCase())).sort((a,b)=>b.score-a.score||a.name.localeCompare(b.name));
 const rows=townGroup==='relation'?TOWN_ROWS.map(([k,name,look,note])=>[name,look,note,list.filter(r=>townRow(r)===k)]):[...new Set(list.map(r=>provinceName(+r.q,+r.r)||'Határvidék'))].sort().map(p=>[p,'calm','provincia',list.filter(r=>(provinceName(+r.q,+r.r)||'Határvidék')===p)]);
 return rows.filter(x=>x[3].length).map(([name,look,note,towns])=>`<article class="army-row ${look}"><div class="army-name"><h3>${esc(name)}</h3><em>${towns.length}</em> ${towns.length>1?'település':'település'}<br>${note}</div><div class="army-men towns">${towns.map(townTile).join('')}</div></article>`).join('')||`<p class="notice">${S.relations.length?'Nincs ilyen nevű település.':'Még nem ismersz egyetlen helyőrséget sem. Küldj szakaszt a világtérképen egy felderítetlen területre.'}</p>`
}
function diplomacy(){
 if(shut('diplomacy')&&diploTab!=='news')return lockPage('diplomacy');
 const tabs=`<div class="tabs">${[['garrisons','Helyőrségek és városok'+(S.requests.some(x=>x.status==='open')?` (${S.requests.filter(x=>x.status==='open').length})`:'')],['news','Hírek'+(merchantNews()?' (új)':'')]].map(([id,n])=>`<button class="${diploTab===id?'selected':''}" onclick="diploTab='${id}';diplomacy()">${n}</button>`).join('')}</div>`;
 if(diploTab==='news')return newsTab(tabs);
 const chosen=S.relations.find(r=>+r.id===townPick);
 view('Diplomácia',`<div class="panel">${tabs}<div class="title-row"><div><h2>Helyőrségek és városok</h2><p class="sub">Kattints egy településre: alul megnyílik az adatlapja, ahonnan követet küldhetsz és szerződést köthetsz.</p></div><div class="count-badge">${S.relations.length}<small>ismert hely</small></div></div>
 ${S.requests.length?`<div class="storybeat"><h3>Segítséget kérnek tőled</h3>${S.requests.map(requestCard).join('')}</div>`:''}
 ${S.loans.length?`<div class="storybeat"><h3>Tartozásaid</h3>${S.loans.map(l=>`<div class="title-row"><span>${esc(l.name)}: <b>${moneyText(l.amount)}</b> · ${l.overdue?'<span class="bad">lejárt: a következő bevételedből vonjuk le, addig naponta romlik a kapcsolat</span>':`automatikus levonás ${timer(l.due_at)} múlva`}</span><button class="small" onclick="doAct('loan_repay',{id:${l.id}})" ${+S.state.gold<l.amount?'disabled':''}>Visszafizetés most</button></div>`).join('')}</div>`:''}
 <div class="dip-tools"><div class="chips" role="group" aria-label="Csoportosítás">${[['relation','Viszony szerint'],['province','Provincia szerint']].map(([k,n])=>`<button class="chip ${townGroup===k?'on':''}" aria-pressed="${townGroup===k}" onclick="townGroup='${k}';diplomacy()">${n}</button>`).join('')}</div>${S.relations.length>7||townFind?`<input type="search" placeholder="Keresés név szerint" aria-label="Keresés név szerint" value="${esc(townFind)}" oninput="townFind=this.value;$('#towns').innerHTML=townBoard()">`:''}</div>
 <div class="army" id="towns">${townBoard()}</div><div class="army-foot"><span>A szám a kapcsolat, −100 és +100 között.</span><span>✓ érvényes szerződés</span><span>! válaszra vár</span></div>
 ${chosen?`<div class="army-pick"><div class="title-row"><div class="eyebrow">KIJELÖLT TELEPÜLÉS · ${esc(relationName(+chosen.score).toUpperCase())} KAPCSOLAT</div><button class="small" onclick="pickTown(0)">× Bezárás</button></div>${townSheet(chosen)}</div>`:''}${back()}</div>`)
}
/** Levél vagy kölcsönajánlat a kijelölt településtől. */
function townMessage(r){
 const m=S.diplomacyMessages.find(x=>+x.relation_id===+r.id),loan=m?.kind==='loan';if(!loan&&m?.kind!=='letter')return '';
 return `<div class="message"><b>${loan?'Kölcsönajánlat':'Levél'}</b><p>${loan?`Most ${moneyText(m.loan_amount)}, visszafizetés ${m.repay_days} nap múlva: ${moneyText(m.repay_amount)}.`:esc(m.message)}</p>${loan&&m.status!=='new'?`<small>${({accepted:'Felvetted a kölcsönt.',declined:'Elutasítottad.',repaid:'Visszafizetve.'})[m.status]||''}</small>`:''}${loan&&m.status==='new'?`<div class="btnrow"><button class="small primary" onclick="doAct('diplomacy_loan',{id:${m.id},accept:1})">Kölcsön felvétele (${money(m.loan_amount,'+')})</button><button class="small" onclick="doAct('diplomacy_loan',{id:${m.id},accept:0})">Elutasítás</button></div>`:''}</div>`
}
/** A település adatlapja: a Diplomácia oldalon a tábla alatt, a térképről ablakban nyílik. A sereg bontása a névből következik, ezért állandó. */
function townSheet(r,modal=false){
 const id=+r.id,seed=[...r.name+r.commander_name].reduce((a,c)=>(a*31+c.charCodeAt(0))>>>0,7),v=S.rules.virtues[r.trait],home=S.mapCells.find(h=>+h.is_home===1),far=hexDistance({q:+r.q,r:+r.r},{q:+home.q,r:+home.r}),n=+r.troop_count,horse=Math.round(n*(8+seed%10)/100),bows=Math.round(n*(18+seed%9)/100),age=34+seed%17,years=age-18-seed%3,s=+r.score,sent=+r.last_envoy_day===+S.state.day_counter,gifts=S.items.filter(i=>+i.qty>0&&S.rules.gifts.includes(i.slug)),prov=provinceName(+r.q,+r.r),act=call=>modal?`garrisonSheet(${id},${call})`:call;
 return `<div class="sheet sheet-cols"><section><div class="character-portrait"><div class="portrait-medallion">${initials(r.commander_name)}</div><div><div class="eyebrow">${r.kind==='fort'?'PARANCSNOK':'VÁROSPARANCSNOK'}</div><h2>${esc(r.commander_name)}</h2><small>${age} éves · ${years} éve szolgál</small></div></div>
 ${v?`<div class="message tip"><b>${v[0]}</b><p>${v[1][0].toUpperCase()+v[1].slice(1)}.</p></div>`:''}
 <h3 style="margin-top:14px">${esc(r.name)}</h3><div class="relation"><div class="title-row"><span>${relationName(s)} kapcsolat</span><b>${s>0?'+':''}${s}</b></div><div class="relation-bar"><i style="left:${(s+100)/2}%"></i></div></div><div class="status-list"><div><span>Fajta</span><b>${placeKind(r)[0]}</b></div>${r.modern_name?`<div><span>Mai neve</span><b>${esc(r.modern_name)}</b></div>`:''}${prov?`<div><span>Provincia</span><b>${esc(prov)}</b></div>`:''}<div><span>Távolság tőletek</span><b>${far} hexa</b></div><div><span>Helyőrség</span><b>${n} fő</b></div><div><span>Ebből</span><b>${n-horse-bows} pedes · ${bows} sagittarius · ${horse} eques</b></div></div>
 <button class="small" onclick="closeModal();showHex(${r.q},${r.r})">Mutasd a térképen</button></section><section>${townMessage(r)}
 ${shut('diplomacy')?lockCard('diplomacy','Követjárás és szerződések'):`<h3>Követjárás</h3><p class="sub">A követ egyszerre egy darab ajándékot visz: ellátmányt vagy málhába való tárgyat. Az ajándék +6 kapcsolat.</p><div class="btnrow"><select id="gift_${id}" data-keep aria-label="Ajándék" ${sent?'disabled':''}><option value="0">Ajándék nélkül</option>${gifts.map(i=>`<option value="${i.id}">Ajándék: 1 ${esc(i.name.toLowerCase())} (raktárban ${i.qty})</option>`).join('')}</select>${sent?'<button disabled>A követ ma már járt itt</button>':`<div class="envoy">${stepButton('envoy:'+id,S.envoyCsp,'Követ küldése',act(`doAct('diplomacy_action',{id:${id},gift_item:$('#gift_${id}').value})`))}</div>`}</div>
 ${jointLine(r)}<h3 style="margin-top:14px">Szerződések</h3>${Object.entries(S.rules.treaties).map(([k,[name,need,text]])=>{const has=hasTreaty(id,k);return `<div class="treaty ${has?'on':''}"><div><b>${name}</b><small>${text}</small></div>${has?'<span class="pill ok">✓ érvényben</span>':s<need?`<span class="pill">+${need} kapcsolat kell</span>`:stepButton(`treaty:${k}:${id}`,Math.max(1,S.rules.treatyCsp-(S.bonus.treaty||0)),'Megkötés',act(`doAct('treaty_sign',{id:${id},kind:'${k}'})`),false,true)}</div>`}).join('')}${cityPlanBox(r,s,act)}`}</section></div>`
}
/** Kik jönnének most közös útra? kind: campaign vagy trip. */
const allies=()=>shut('diplomacy')?[]:S.neighbours.filter(n=>n.score>=S.rules.joint.score&&!n.busy&&!n.wait);
function jointLine(r){
 const n=S.neighbours.find(x=>x.id===+r.id),J=S.rules.joint;if(!n)return '';
 return `<h3 style="margin-top:14px">Közös út</h3><div class="treaty ${n.busy?'on':''}"><div><b>${n.campaign} harcos hadjáratra, ${n.trip} veszélyes ösvényre</b><small>Az induláskor hívhatod őket. A hadjáraton a keresetük ${Math.round(J.ours*100)}%-a a tiétek, az ösvényen a pénz ${Math.round(J.theirs*100)}%-át viszik. Ha sikerül: +${J.relation} kapcsolat.</small></div>${n.busy?'<span class="pill ok">veletek vannak</span>':n.score<J.score?`<span class="pill">+${J.score} kapcsolat kell</span>`:n.wait?`<span class="pill">${n.wait} nap múlva jöhetnek</span>`:'<span class="pill ok">✓ jönnének</span>'}</div>`
}
/** A városok mesterei tervlapokat másolnak a kovácsműhelynek, ha jó a kapcsolat. */
function cityPlanBox(r,s,act){
 const c=S.cityPlans[r.id];if(!c||shut('smithy'))return '';
 const got=S.planLog.list.filter(x=>x.from===r.name&&S.rules.smith.plans[x.plan]).reverse();
 return `<h3 style="margin-top:14px">Tervlap a kovácsműhelynek</h3>${got.length?`<p class="sub">Innen már megvan: ${got.map(x=>`<b>${esc(S.rules.smith.plans[x.plan].name)}</b> (${x.have}/${S.rules.smith.plans[x.plan].pages} lap, ${x.day}. nap)`).join(', ')}. <button class="linkish" onclick="planNotes()">Tervrajzok</button></p>`:''}${!c.any?'<p class="sub">Az itteni mester már nem tud újat mutatni.</p>':`<div class="treaty"><div><b>A város mestere</b><small>${esc(c.text)} Jó kapcsolatért lemásoltat egy lapot.</small></div>${c.wait?`<span class="pill">${c.wait} nap múlva újra</span>`:s<c.score?`<span class="pill">+${c.score} kapcsolat kell</span>`:stepButton('plan:'+r.id,S.rules.smith.planCsp,'Lemásolás',act(`doAct('plan_copy',{id:${r.id}})`),false,true)}</div>`}`
}
async function garrisonSheet(id,wait){if(wait){const last=planLast();await wait;if(planLast()>last)return}const r=S.relations.find(x=>+x.id===id);if(r)openModal(townSheet(r,true)+'<div class="btnrow"><button onclick="closeModal()">Bezárás</button></div>')}

// [HÍREK] Amit a kereskedő eddig elmesélt.
/** A régi #news cím is a diplomácia hírek fülére visz. */
function news(){page='diplomacy';diploTab='news';render()}
function newsTab(tabs){
 view('Diplomácia',`<div class="panel">${tabs}<h2>Hírek a világból</h2><p class="sub">Új híreket a vándorkereskedő hoz, és csak addig hallgathatod meg őket, amíg itt van. Útközben elejtett futárleveleket is találhattok. A kereskedő minden ${S.rules.merchant.value_every}. híre felfedezés: új helyőrség, város, hegyvonulat vagy kikötő kerül a térképre.</p>${merchantBox()}<div class="news">${S.news.map(newsCard).join('')||'<p class="sub">Még nem hallottatok híreket.</p>'}</div>${back()}</div>`)
}
function navBadges(){[['diplomacy',S.requests.filter(x=>x.status==='open').length+ +merchantNews(),'Kérés vagy hír vár rád'],['quests',S.quests.filter(q=>q.done).length+ +!!S.urgent+ +!!(S.saga?.ready||S.saga?.end),'Átvehető jutalom, sürgős hír vagy döntés']].forEach(([p,n,title])=>{const b=document.querySelector(`nav [data-page=${p}]`);b.querySelector('i')?.remove();if(n)b.insertAdjacentHTML('beforeend',`<i title="${title}">${n}</i>`)})}

// [HADJÁRATOK] Az egység odaér, naponta zsoldot gyűjt, és visszahívás után hozza haza.
const province=name=>S.rules.provinces[name]||S.rules.provinceDefault;
function campaign(){
 const R=S.rules;
 view('Hadjáratok',`<div class="panel"><h2>Szolgálat a provinciákban</h2><p class="sub">Az egység a célállomáson minden teljes nap után pénzt és XP-t gyűjt, legfeljebb ${R.maxService} napig. A jutalmat hazatéréskor kapod meg, ezért érdemes időben visszahívni.</p>
 <h3 style="margin-top:16px">Aktív hadjáratok</h3>${S.assignments.map(a=>{const d=+a.service_days,at=a.status==='at_destination',max=d>=R.maxService;return `<div class="campaign-row"><div><b>${esc(a.soldier_name||a.squad_name)}</b><br><small>${esc(a.province_name)} · ${a.soldiers} katona${a.horses.length?' · ♞ '+esc(a.horses.join(', ')):''}${a.commander_id?' · parancsnokkal':''}${a.ally?` · velük ${a.ally_men} harcos innen: ${esc(a.ally)}`:''}</small></div><div>${at?`Szolgálatban: <b>${d}/${R.maxService} nap</b> · eddigi jutalom ${COIN} <b class="good">${money(a.reward.gold)}</b>, ${a.reward.xp} XP fejenként${max?'<br><span class="bad">Tovább nem nő, hívd haza.</span>':''}${bar(d/R.maxService*100)}`:a.status==='outbound'?`Megérkezik ${timer(a.arrival_at)} múlva`:`Hazaér ${timer(a.return_at)} múlva · ${d?`hoz: ${COIN} ${money(a.reward.gold)}, ${a.reward.xp} XP`:'jutalom nélkül'}`}</div>${a.status==='returning'?'<span class="pill">úton hazafelé</span>':`<button class="${max?'primary':''}" onclick="recall(${a.id})">${at?'Hazahívás':'Visszafordítás'}</button>`}</div>`}).join('')||'<p class="sub">Most nincs aktív hadjárat.</p>'}
 <h3 style="margin-top:20px">Hova mehetnek?</h3><p class="sub">Két szomszédos provincia áll nyitva, és egyszerre egy hadjárat folyhat. A lakattal jelölteket a későbbi döntéseid nyitják meg.</p><div class="empire"><div><canvas id="empire" width="1200" height="640" aria-label="A birodalom provinciái"></canvas><div id="pins"></div></div></div>
 <div class="grid">${S.provinces.map((p,n)=>{const i=province(p.name),busy=S.assignments.find(a=>+a.province_id!==+p.id),here=S.assignments.some(a=>+a.province_id===+p.id);return `<div class="card province-card ${p.open?'':'off'}" id="prov-${p.id}"><h3><em>${n+1}.</em> ${esc(p.name)} ${p.open?'':padlock}</h3><p class="sub">${esc(i.text||p.description)}</p>${peopleLine(p.name)}<p class="sub">Menetidő: <b>${i.days} nap</b> oda és vissza is<br>Bevétel: ${COIN} <b>${String(i.pay).replace('.',',')} ezüst</b> katonánként naponta</p>${p.open?`<small>Egy szakasznak ez kell hozzá:</small><div class="needs">${Object.entries(i.needs).map(([k,n])=>{const m=itemBySlug(k);return `<span class="need" title="${esc(m.name)}${S.rules.packItems[k]?' (az úton elfogy)':''}"><img src="${asset(m.image)}" alt="">${n} ${esc(m.name.toLowerCase())}</span>`}).join('')}</div>${busy?`<p class="sub">Most itt folyik hadjárat: <b>${esc(busy.province_name)}</b>. Ha onnan mindenki hazaért, ide is indulhattok.</p>`:`<button class="primary" onclick="campaignModal(${p.id})">Áttekintés${here?' · még egy egység':''}</button>`}`:'<p class="sub"><b>Még zárva.</b> Egy későbbi döntésed nyitja meg.</p>'}</div>`}).join('')}</div>${back()}</div>`);
 drawEmpire()
}
/** A hadjáratok kis térképe: minden provincia egy szín, a célpontokon számozott jel. A rajz egyszer készül el. */
const PIN_SIDE={'Germania Superior':'up',Pannonia:'up',Moesia:'right',Italia:'left',Dalmatia:'low'};let empireArt=null;
function drawEmpire(){
 const c=$('#empire');if(!c)return;const W=c.width,H=c.height,ctx=c.getContext('2d'),cs=Math.cos(MAP_YAW),sn=Math.sin(MAP_YAW),flat=(q,r)=>{const x=Math.sqrt(3)*(q+r/2),y=1.5*r;return [x*cs-y*sn,x*sn+y*cs]};
 if(!empireArt){
  const cells=[];for(let r=-60;r<220;r++)for(let q=-120;q<260;q++){const id=WorldMap.province(q,r);if(id||WorldMap.isLand(q,r))cells.push([...flat(q,r),id])}
  const mine=cells.filter(x=>x[2]),xs=mine.map(x=>x[0]),ys=mine.map(x=>x[1]),span=a=>a.reduce(([l,h],v)=>[Math.min(l,v),Math.max(h,v)],[1e9,-1e9]),[x0,x1]=span(xs),[y0,y1]=span(ys),k=Math.min((W-40)/(x1-x0),(H-40)/(y1-y0)),ox=(W-k*(x1+x0))/2,oy=(H-k*(y1+y0))/2;
  empireArt={img:document.createElement('canvas'),at:(q,r)=>{const [x,y]=flat(q,r);return [(x*k+ox)/W*100,(y*k+oy)/H*100]}};empireArt.img.width=W;empireArt.img.height=H;const g=empireArt.img.getContext('2d'),R=k*1.12;
  g.fillStyle='#24566c';g.fillRect(0,0,W,H);const open=S.provinces.filter(p=>p.open).map(p=>p.map),aim=S.provinces.filter(p=>!p.open).map(p=>p.map),tone=['#8c9660','#a08d58','#7f9172','#998a6c'];
  for(const [x,y,id] of cells){const name=PROVINCES[id];g.fillStyle=!id?'#4d5a4a':open.includes(name)?'#7fb24a':aim.includes(name)?'#b99a5c':tone[id%4];g.beginPath();g.arc(x*k+ox,y*k+oy,R,0,7);g.fill()}
 }
 ctx.drawImage(empireArt.img,0,0);
 const spot=name=>labelSpots().find(l=>l.name===name),home=S.mapCells.find(h=>+h.is_home===1),pin=(at,cls,title,text,go='',name='')=>`<button class="pin ${cls}" style="left:${at[0]}%;top:${at[1]}%" title="${esc(title)}" aria-label="${esc(title)}" ${go}>${text}${name?`<span>${esc(name)}</span>`:''}</button>`;
 $('#pins').innerHTML=pin(empireArt.at(+home.q,+home.r),'home','A helyőrséged','★')+S.provinces.map((p,n)=>{const l=spot(p.map);return l?pin(empireArt.at(l.q,l.r),(p.open?'':'off ')+(PIN_SIDE[p.name]||''),`${n+1}. ${p.name}${p.open?'':', még zárva'}`,p.open?n+1:padlock,`onclick="$('#prov-${p.id}').scrollIntoView({block:'center',behavior:'smooth'})"`,p.name):''}).join('')
}

function recall(id){const a=S.assignments.find(x=>+x.id===id),run=()=>doAct('campaign_return',{id});if(+a.service_days>=1)return run();ask('Visszahívod az egységet?','Még nincs teljes szolgálati napja, ezért jutalom nélkül tér haza.','Igen, jöjjenek haza',run)}
/** Felderítőút megszakítása: az ösvényről és az állatok elől is ide vezet a gomb. */
function turnBack(){ask('Hazatértek?',`Eddig ${S.journey.step} állomást tettetek meg, az ösvény ${S.route.csp} állomásból áll. Ha most visszafordultok, az út véget ér, és az ösvény végén járó jutalom elvész.`,'Igen, haza',()=>doAct('journey_abort'))}
/** Az összeállítás alatt álló hadjárat: a választás a málha feltöltése után is megmarad. */
let camp2=null;
const horseLimit=n=>Math.max(1,Math.ceil(n/2));
function campaignModal(id){camp2={id,unit:'',horses:[],commander:false,ally:0};drawCampaign()}
/** Az egység, a kötelező felszerelés és a várható bevétel egy helyen. */
function campaignPlan(){
 const p=S.provinces.find(x=>+x.id===camp2.id),i=province(p.name),[kind,id]=camp2.unit.split(':'),single=kind==='soldier',men=homeSoldiers().filter(s=>single?+s.id===+id:+s.squad===+id),squad=single?+(men[0]?.squad??0):+id;
 const needs=Object.entries(single?S.rules.singleNeeds:i.needs).map(([slug,need])=>{const have=Math.min(need,men.reduce((a,s)=>a+carries(s.id,slug),0));return {slug,need,have,item:itemBySlug(slug),used:S.rules.packItems[slug]}});
 const own=ownHorses(men),max=S.rules.maxService,ally=allies().find(n=>n.id===camp2.ally),gold=Math.floor((men.length+(ally?ally.campaign*S.rules.joint.ours:0))*i.pay*max*(1+(S.bonus.loot||0)/100+Math.min(own+camp2.horses.length,horseLimit(men.length))*S.rules.horseBonus+S.rules.ranks[S.career.rank].loot+(camp2.commander?S.commanderTotals.loot_bonus:0))+.0001);
 return {p,i,kind,id,men,squad,needs,ready:needs.every(n=>n.have>=n.need),max,gold,own,limit:horseRoom(men)}
}
function drawCampaign(){
 const squads=readySquads(),single=roadSoldiers().filter(s=>S.squads.find(q=>+q.squad===+s.squad).available_count>4),units=[...squads.map(s=>'squad:'+s.squad),...single.map(s=>'soldier:'+s.id)],taken=S.assignments.some(a=>a.commander_id);
 if(!units.length)return openModal('<h3>Hadjárat</h3><p class="notice">Most nincs kiküldhető egység. A szakaszokban legalább négy katonának itthon kell maradnia, vagy a teljes szakasznak kell mennie. A Helyőrség emberei nem küldhetők el.</p><div class="btnrow"><button onclick="closeModal()">Bezárás</button></div>');
 if(!units.includes(camp2.unit))camp2.unit=units[0];const horses=readyHorses();camp2.horses=camp2.horses.filter(h=>horses.some(x=>+x.id===h));let c=campaignPlan();if(camp2.horses.length>c.limit){camp2.horses.length=c.limit;c=campaignPlan()}
 const pick=(on,action,inner,cls='',off='')=>`<button class="pick ${cls} ${on?'picked':''}" aria-pressed="${on}" onclick="${action}" ${off}>${inner}</button>`,alone=c.kind==='soldier',scroll=$('#modal .modalbox')?.scrollTop||0;
 openModal(`<div class="campaign-pick"><div class="eyebrow">HADJÁRAT · ÁTTEKINTÉS</div><h2>${esc(c.p.name)}</h2><p class="sub">${c.i.days} nap oda, legfeljebb ${c.max} nap szolgálat, ${c.i.days} nap vissza. Katonánként naponta ${String(c.i.pay).replace('.',',')} ezüst.</p>
 <h3 class="step-title"><i>1</i>Ki menjen?</h3>${squads.length&&single.length?`<div class="tabs"><button class="${alone?'':'selected'}" onclick="camp2.unit='squad:${squads[0].squad}';drawCampaign()">Teljes szakasz</button><button class="${alone?'selected':''}" onclick="camp2.unit='soldier:${single[0].id}';drawCampaign()">Egyetlen katona</button></div>`:''}
 <div class="pick-grid">${alone?single.map(s=>pick('soldier:'+s.id===camp2.unit,`camp2.unit='soldier:${s.id}';drawCampaign()`,`<span class="face">${bust(s)}</span><span><b>${esc(s.name)}</b><small>${esc(s.unit)} · ${s.level}. szint · harcérték ${s.power}<br>${esc(squadName(s.squad))}</small></span>`,'horse')).join(''):squads.map(q=>squadPick(q,'squad:'+q.squad===camp2.unit,`camp2.unit='squad:${q.squad}';drawCampaign()`)).join('')}</div>
 <h3 class="step-title"><i>2</i>Kötelező felszerelés</h3><div class="needs">${c.needs.map(n=>`<span class="need ${n.have>=n.need?'ok':'missing'}" title="${n.used?'Az úton elfogy':'Hazatéréskor visszakapod'}"><img src="${asset(n.item.image)}" alt="">${esc(n.item.name)} ${n.have}/${n.need}${n.used?' · elfogy':''}</span>`).join('')}</div>
 ${c.ready?'<p class="sub good">Minden megvan, az egység indulhat.</p>':`<p class="sub">Ezt az induló katonáknak kell magukkal vinniük. A gomb a raktárból szétosztja köztük, ami hiányzik; mindig az kapja, akinél a legkevesebb van.</p><button onclick="doAct('pack_load',{province_id:${camp2.id},kind:'${c.kind}',${c.kind==='squad'?'squad':'soldier_id'}:${c.id}},drawCampaign)">Hiányzó holmi kiosztása a raktárból</button>`}
 ${c.own?`<p class="sub" style="margin-top:12px">♞ ${c.own} lovas a saját lován megy.</p>`:''}<h3 class="step-title"><i>3</i>Visztek málhás lovat?</h3><p class="sub">Legfeljebb ${c.limit} mehet, most ${camp2.horses.length} van kijelölve. Lovanként +${Math.round(S.rules.horseBonus*100)}% pénz.</p><div class="pick-grid">${horses.map(h=>{const on=camp2.horses.includes(+h.id);return pick(on,`toggleCampHorse(${h.id})`,`<span class="pick-icon">${horsePic(h)}</span><span><b>${esc(h.name)}</b><small>Állapota ${h.condition}% · ${on?'veletek tart':'itthon marad'}</small></span>`,'horse',!on&&camp2.horses.length>=c.limit?'disabled':'')}).join('')||'<p class="sub">Most nincs útra kész málhás lovad.</p>'}</div>
 <h3 class="step-title"><i>4</i>Ki vezesse?</h3><div class="pick-grid">${pick(!camp2.commander,'camp2.commander=false;drawCampaign()',`<b>${alone?'Magában megy':'A szakasz maga'}</b><small>A parancsnok itthon marad.</small>`)}${pick(camp2.commander,'camp2.commander=true;drawCampaign()',`<b>${esc(S.commander.name)}</b><small>${taken?'Már egy másik hadjáratot vezet.':`A parancsnok vezeti: +${Math.round(S.commanderTotals.loot_bonus*100)}% pénz`}</small>`,'',taken?'disabled':'')}</div>
 ${shut('diplomacy')?'':`<h3 class="step-title"><i>5</i>Jöjjön veletek egy szomszéd?</h3><p class="sub">Aki legalább +${S.rules.joint.score} kapcsolatban van veletek, harcosokat ad. A keresetük ${Math.round(S.rules.joint.ours*100)}%-a a tiétek, a többit hazaviszik, és +${S.rules.joint.relation} a kapcsolat.</p><div class="pick-grid">${pick(!camp2.ally,'camp2.ally=0;drawCampaign()','<b>Egyedül megyünk</b><small>Senkivel sem kell osztozni.</small>')}${allies().slice(0,6).map(n=>pick(camp2.ally===n.id,`camp2.ally=${n.id};drawCampaign()`,`<b>${esc(n.name)}</b><small>${n.campaign} harcos · +${n.score} kapcsolat</small>`)).join('')}</div>${allies().length?'':'<p class="sub">Most senki sem tud jönni.</p>'}`}
 <div class="depart"><div><small>Indul</small><b>${esc(alone?c.men[0]?.name:squadName(c.squad))}</b> · ${esc(c.p.name)} · ${2*c.i.days+c.max} nap<br>Teljes szolgálattal ${COIN} <b class="good">${money(c.gold)}</b>${c.ready?'':'<br><span class="bad">Előbb pótold a hiányzó felszerelést.</span>'}</div><div class="btnrow" style="margin:0"><button onclick="closeModal()">Mégse</button><button class="primary big" onclick="sendCampaign()" ${c.ready?'':'disabled'}>Kiküldés</button></div></div></div>`);
 const box=$('#modal .modalbox');if(box)box.scrollTop=scroll
}
function toggleCampHorse(id){camp2.horses=camp2.horses.includes(id)?camp2.horses.filter(h=>h!==id):[...camp2.horses,id];drawCampaign()}
function sendCampaign(){const c=campaignPlan();closeModal();doAct('campaign_send',{province_id:camp2.id,kind:c.kind,[c.kind==='squad'?'squad':'soldier_id']:c.id,horses:camp2.horses.join(','),commander:camp2.commander?1:0,ally:camp2.ally})}

// [FEJLESZTŐI FÜL] Csak admin módban: tárgyak és állatok egyensúlyozása, idő léptetése.
const DEV_GROUPS={weapon:'Fegyverek',bow:'Íjak',armor:'Vértek',shield:'Pajzsok',helmet:'Sisakok',boots:'Cipők',ring:'Gyűrűk',beasts:'Erdei állatok',barb:'Barbárok és szörnyek'};let devTab='weapon',devWho='all',devItem='',devStat='strength';
const devList=g=>g==='ring'?Object.keys(S.rules.smith.rings):Object.keys(S.rules.smith.bases).filter(k=>S.rules.smith.bases[k].group===g);
/** A regisztrált játékosok; csak a tulajdonos kapja meg a szervertől. */
function playersPanel(){
 if(!S.players)return '';const n=S.players.length;
 return `<h3 style="margin-top:18px">Játékosok (${n})</h3><p class="sub">Az admin a saját játékában minden fejlesztői gombot használhat. Adminjogot csak te adhatsz.</p><div class="players">${S.players.map(p=>{const me=+p.id===S.userId,ad=p.role==='admin';return `<div><span><b>${esc(p.username)}</b><small>regisztrált: ${esc(p.created_at.slice(0,10))}${+p.is_active?'':' · inaktív'}</small></span><span class="tag ${ad?'admin':''}">${me?'tulajdonos':ad?'admin':'játékos'}</span>${me||!+p.is_active?'':`<button class="small ${ad?'':'primary'}" onclick="setRole(${p.id},${ad?0:1})">${ad?'Adminjog visszavétele':'Legyen admin'}</button>`}</div>`}).join('')}</div>`
}
function setRole(id,on){const p=S.players.find(x=>+x.id===id);ask(on?'Adminjogot adsz?':'Visszaveszed az adminjogot?',`A játékos neve: <b>${esc(p.username)}</b>. ${on?'Adminként a saját játékában minden fejlesztői gombot használhat.':'Ezután sima játékosként játszik tovább.'}`,on?'Legyen admin':'Visszaveszem',()=>doAct('set_player_role',{user_id:id,admin:on}))}
function developer(){
 view('Fejlesztői fül',`<div class="panel"><h2>Időtekerő</h2><p class="sub">Az idő ugyanúgy telik, mintha várnál: jön a CSP, hazaérnek a szakaszok, elkészülnek a munkák, és a betörők is megérkeznek. Most: <b>${S.state.day_counter}. nap</b>. Csak a te játékodra hat.</p><div class="btnrow">${[[1,'+1 óra'],[6,'+6 óra'],[24,'+1 nap'],[72,'+3 nap'],[168,'+1 hét']].map(([h,n])=>`<button class="${h===24?'primary':''}" onclick="doAct('dev_time',{hours:${h}})">${n}</button>`).join('')}</div>${unlockLog()}<h2 style="margin-top:18px">Játékadatbázis és egyensúlyozás</h2><p class="sub">Az itteni tárgybónuszok és állatértékek közvetlenül számítanak a harcértékbe. Az árak és jutalmak az auth/lib/game-rules.php fájlban vannak.</p><div class="btnrow"><button onclick="doAct('dev_add_csp')">+20 CSP</button><button onclick="doAct('dev_xp',{who:'commander',amount:0})">Parancsnok +1 szint</button><button onclick="doAct('dev_unlock_all')">Minden lakat kinyitása</button><button class="danger" onclick="resetGame()">Játék alaphelyzetbe állítása</button></div>
${playersPanel()}
 <h3 style="margin-top:18px">Új katona</h3><p class="sub">Azonnal, ingyen érkezik a Helyőrségbe. A vezető ${S.rules.trainings.leader.level}. szintű, és az első vezető nélküli alakulat élére áll.</p><div class="btnrow">${Object.entries(S.rules.units).map(([k,u])=>`<button onclick="doAct('dev_add_soldier',{unit:'${k}'})">+ ${u.icon} ${u.name}</button>`).join('')}<button onclick="doAct('dev_add_soldier',{unit:'leader'})">+ ★ Alakulatvezető</button></div>
 <h3 style="margin-top:18px">Tapasztalat a katonáknak</h3><div class="btnrow dev-xp"><label class="field">Kinek<select id="dev_who" onchange="devWho=this.value"><option value="all">Minden katona</option>${S.squads.filter(q=>+q.soldier_count).map(q=>`<option value="squad:${q.squad}">${esc(q.name)} (egész alakulat)</option>`).join('')}${S.squads.map(q=>{const l=S.soldiers.filter(s=>+s.squad===+q.squad);return l.length?`<optgroup label="${esc(q.name)}">${l.map(s=>`<option value="soldier:${s.id}">${esc(s.name)} · ${esc(s.unit)} · ${s.level}. szint · ${s.experience} XP</option>`).join('')}</optgroup>`:''}).join('')}</select></label><button onclick="doAct('dev_xp',{who:devWho,amount:0})">+1 szint</button><button onclick="doAct('dev_xp',{who:devWho,amount:50})">+50 XP</button><button onclick="doAct('dev_xp',{who:devWho,amount:500})">+500 XP</button></div>
 <h3 style="margin-top:18px">Tárgyak, állatok, barbárok és szörnyek</h3><div class="tabs">${Object.entries(DEV_GROUPS).map(([g,n])=>`<button class="${devTab===g?'selected':''}" onclick="devTab='${g}';devItem='';developer()">${n}</button>`).join('')}</div>${devTab==='beasts'?'':devTab==='barb'?'<p class="sub" style="margin-top:8px">Kattints egy harcosra, és írd át az erejét. A mentett értékek minden játékosnál azonnal élnek. Az életerő és a támadás a játékos katonáinak erejével együtt nő. A ✎ jelűt már átírtad.</p>':'<p class="sub" style="margin-top:8px">Fentről lefelé ez a játékbeli bevezetés sorrendje. A ✎ jelűhöz írtál az „A kódba” mezőbe. A mentett értékek minden játékosnál azonnal élnek.</p>'}<div class="devsplit"><div>${devTab==='barb'?barbList():devTab==='beasts'?S.animals.map(a=>`<button class="devitem" onclick="animalEdit(${a.id})">${esc(a.name)} · életerő ${a.hp}</button>`).join('')+'<button class="devitem" onclick="animalEdit(0)">+ Új állat</button>':devList(devTab).map((k,n)=>{const i=itemBySlug(k);return `<button class="devitem pic ${k===devItem?'on':''}" onclick="devEdit('${k}')"><img src="${asset(i.image)}" alt="" loading="lazy"><span>${n+1}. ${esc(i.name)}${S.itemNotes?.[k]?' ✎':''}<small>${bonusText(i.bonus)||'nincs bónusza'}</small></span></button>`}).join('')}</div><div id="devdetail" class="card"><p class="sub">Válassz egy elemet a listából.</p></div></div>
 <h3 style="margin-top:18px">Banditahelyek (előkészítve)</h3><p class="sub">Ezek az ellenfelek a képeidből készültek, de még egyik sem szerepel a játékban. Mondd meg, melyik milyen helyre kerüljön, és a javasolt értékekből indulunk.</p><div class="lair-grid">${Object.values(S.lairFoes).map(f=>`<div class="card"><img src="${asset(f.image)}" alt="" loading="lazy"><b>${esc(f.name)}</b><small>${f.hp} életerő · ${f.attack} támadás<br>⚔ ${f.defense} · ➶ ${f.guard} védelem${f.ranged?'<br>távolról támad':''}</small></div>`).join('')}</div>${back()}</div>`);
 const who=$('#dev_who');who.value=devWho;if(!who.value)who.value=devWho='all';if(devTab==='barb'){devItem?barbEdit(devItem):barbPeople(barbNow)}else if(devItem&&devTab!=='beasts')devEdit(devItem)
}
/** A Barbárok lap: népenként a harcosok, jobb oldalt egy harcos lapja vagy a nép törzsei a próbával. */
let barbNow='german';
const barbOwn=b=>Object.keys(b.base).some(k=>b[k]!==b.base[k])||!!S.itemNotes?.['barb_'+b.key];
const barbList=()=>Object.entries(S.rules.peoples).map(([k,p])=>`<button class="devitem people-head" onclick="barbPeople('${k}')"><b>${p.name}</b><small>${p.near.join(', ')||'a hegyi ösvényeken'}</small></button>${Object.values(S.barbarians).filter(b=>b.people===k).map(b=>`<button class="devitem pic ${b.key===devItem?'on':''}" onclick="barbEdit('${b.key}')"><img src="${asset(b.image)}" alt="" loading="lazy"><span>${esc(b.name)}${b.chief?' ★':''}${barbOwn(b)?' ✎':''}<small>${dec(b.hp)} életerő · ${dec(b.attack)} támadás · ⚔&nbsp;${dec(b.defense)} · ➶&nbsp;${dec(b.guard)}${b.ranged?' · lő':''}</small></span></button>`).join('')}`).join('');
const barbMark=()=>document.querySelectorAll('.devitem.pic').forEach(b=>b.classList.toggle('on',b.getAttribute('onclick')===`barbEdit('${devItem}')`));
function barbEdit(k){
 devItem=k;const b=S.barbarians[k],edit=S.canEditItems,off=edit?'':'disabled';barbNow=b.people;barbMark();
 $('#devdetail').innerHTML=`<div class="dev-head"><img src="${asset(b.image)}" alt="${esc(b.name)}"><div><h3>${esc(b.name)}</h3><p class="sub">${S.rules.peoples[b.people].name}${b.chief?' · vezér, csapatonként egy':''}<br>${b.trail?'A hegyi ösvényeken él. Az új értékek a következő találkozástól élnek.':`Ezekkel jön: ${esc(b.tribes.join(', '))}`}<br>${esc(foeTip(k))}</p></div></div>
 ${edit?'':'<p class="notice">A barbárok adatait csak a tulajdonos írhatja át, mert minden játékosnál érvényesek.</p>'}
 <div class="grid"><label class="field">Név<input id="barb_name" maxlength="40" value="${esc(b.name)}" ${off}></label>${Object.entries(S.rules.barbStats).map(([s,[n]])=>`<label class="field">${n}<input id="barb_${s}" inputmode="decimal" value="${dec(b[s])}" ${off}><small>eredeti: ${dec(b.base[s])}</small></label>`).join('')}<label class="field">Hogyan támad?<select id="barb_ranged" ${off}><option value="0">közelharcban</option><option value="1" ${b.ranged?'selected':''}>messziről</option></select></label></div>
 <label class="field">Leírás (ezt a játékosok is látják)<textarea id="barb_text" maxlength="400" ${off}>${esc(b.text)}</textarea></label>
 ${edit?`<label class="field code-note">A kódba (csak te látod)<textarea id="barb_note" maxlength="2000" placeholder="Például: a medvebőrös az első körben üssön kétszer">${esc(S.itemNotes?.['barb_'+k]||'')}</textarea></label><div class="btnrow"><button class="primary" onclick="saveBarb('${k}')">Mentés</button><button onclick="ask('Visszaállítod az eredeti értékeket?','A név, a számok és a leírás visszaállnak, az „A kódba” szöveg megmarad.','Visszaállítás',()=>doAct('save_barbarian',{barbarian:'${k}',reset:1}))">Eredeti értékek</button><button onclick="barbPeople('${b.people}')">A nép próbája</button></div>`:''}`
}
const saveBarb=k=>doAct('save_barbarian',{barbarian:k,...Object.fromEntries(['name','text','note','ranged',...Object.keys(S.rules.barbStats)].map(s=>[s,$('#barb_'+s).value]))});
/** Egy nép: a törzsei, a próba az itthoni katonák ellen, és egy azonnali betörés. */
async function barbPeople(k){
 devItem='';barbNow=k;barbMark();const p=S.rules.peoples[k],list=[...new Set(Object.values(S.barbarians).filter(b=>b.people===k).flatMap(b=>b.tribes))].sort((a,b)=>a.localeCompare(b,'hu')),box=$('#devdetail');
 box.innerHTML=`<h3>${p.name}</h3><p class="sub">${p.text}${p.near.length?`<br>Itt ők törnek be: <b>${p.near.join(', ')}</b>.`:''}</p><h4>Mennyire erősek?</h4><div id="barbtrial"><p class="sub">Számolom…</p></div>${k==='mountain'?'':`<h4>Próbabetörés</h4><p class="sub">Az itt választott törzs most elindul a te helyőrséged felé, és nagyjából három nap múlva ér oda. Igazi betörés: nyerni és veszíteni is lehet rajta.</p><div class="btnrow"><label class="field">Törzs<select id="barb_tribe">${list.map(t=>`<option>${esc(t)}</option>`).join('')}</select></label><button onclick="ask('Elindítod a próbabetörést?','A törzs a te játékodban támad, a sebesülés és a veszteség is valódi.','Indulhatnak',()=>{const t=$('#barb_tribe').value;doAct('dev_raid',{tribe:t})})">Támadjanak</button></div>`}`;
 const trial=$('#barbtrial');try{const r=await api('barb_trial',{people:k});if(!trial.isConnected)return;trial.innerHTML=`<p class="sub">${k==='mountain'?`A ${r.trial.men} legerősebb itthon lévő katonád ellen, arcvonalban, egyetlen összecsapásban:`:`${r.trial.men} itthon lévő katonád ellen, ugyanennyi barbárral, palánk és szövetséges nélkül:`}</p><table class="deeds"><thead><tr><th>${k==='mountain'?'Hol?':'Törzsek'}</th><th>Győzöl</th><th>Elesik</th></tr></thead><tbody>${r.trial.lines.map(l=>`<tr><td>${esc(l.tribes.join(', '))}</td><td><b class="${l.chance<50?'bad':'good'}">${l.chance}%</b></td><td>${dec(l.down)}</td></tr>`).join('')}</tbody></table>`}catch(e){if(trial.isConnected)trial.innerHTML=`<p class="sub">${esc(e.message)}</p>`}
}
/** Melyik rész melyik napon nyílt ki: az egyensúlyozáshoz. */
const unlockLog=()=>{const d=S.unlockDays||{};return `<details class="smith-levels"><summary>Mikor nyíltak ki a lakatok?</summary><ul class="tree-sum">${Object.entries(S.locks).sort((a,b)=>(d[a[0]]??(a[1].open?-1:999))-(d[b[0]]??(b[1].open?-1:999))).map(([k,l])=>`<li><b>${l.name}</b>: ${l.open?d[k]==null?'nyitva':d[k]+'. nap':'zárva'}</li>`).join('')}</ul></details>`};
/** Új játék ugyanezzel a fiókkal; a szerver a régi mentést félreteszi. */
function resetGame(){openModal(`<h3>Játék alaphelyzetbe állítása</h3><p>A fiókod játéka elölről indul: 0. nap, két nyolcfős szakasz, 2 arany, 40 CSP, csak a kezdő térkép. A játékos- és az adminnézet ugyanazt a játékot mutatja, ezért mindkettőben újraindul.</p><p class="sub">A mostani mentés nem vész el, átkerül a data/player_backups mappába.</p><div class="btnrow"><button class="danger" onclick="closeModal();doReset()">Igen, kezdjük elölről</button><button onclick="closeModal()">Mégse</button></div>`)}
async function doReset(){if(busyRequest)return;busyRequest=true;try{const r=await api('dev_reset_game',{confirm:'ALAPHELYZET'});S=null;openSquads=[];mapSelected=null;await refresh();toast(r.message)}catch(e){toast(e.message,true)}finally{busyRequest=false}}
const devField=(id,label,value,type='text')=>`<label class="field">${label}<input id="${id}" type="${type}" value="${esc(value)}"></label>`;
/** Egy tárgy lapja: kép, értékek és növekedésük, kiszámolt tábla, leírás, és az „A kódba” kérés. */
function devEdit(k){
 if(k!==devItem)devStat={armor:'defense',shield:'defense',helmet:'defense',boots:'speed',bow:'speed'}[devTab]||'strength';
 devItem=k;document.querySelectorAll('.devitem.pic').forEach(b=>b.classList.toggle('on',b.getAttribute('onclick')===`devEdit('${k}')`));
 const R=S.rules.smith,b=R.bases[k],x=R.sheets[k],i=itemBySlug(k),edit=S.canEditItems,off=edit?'':'disabled',num=(part,s)=>`<td><input id="it_${part}_${s}" inputmode="decimal" aria-label="${R.stats[s]}, ${({base:'alap',plus:'pluszonként',color:'színenként'})[part]}" value="${dec(x[part][s]).replace('−','-')}" oninput="devTable()" ${off}></td>`,set=Object.keys(R.stats).filter(s=>x.base[s]||x.plus[s]||x.color[s]).length;
 $('#devdetail').innerHTML=`<div class="dev-head"><img src="${asset(i.image)}" alt="${esc(i.name)}"><div><h3>${esc(i.name)}</h3><p class="sub">A kép alapján <b>${(b||R.rings[k]).slots}</b> tulajdonság illik rá, most ${set} van rajta. Ez csak tanács, többet is adhatsz neki.</p>${b?`<div class="dev-glow">${Object.keys(R.colors).map(c=>`<img src="${asset(gearImage(k,c))}" alt="${colorName(c)}" title="${colorName(c)} fényű" loading="lazy">`).join('')}</div>`:''}</div></div>
 ${edit?'':'<p class="notice">A tárgyadatokat csak a tulajdonos írhatja át, mert minden játékosnál érvényesek.</p>'}
 <div class="table-wrap"><table class="deeds dev-stats"><thead><tr><th></th><th>Alap</th>${b?'<th>+ minden + után</th><th>+ minden szín után</th>':''}</tr></thead><tbody>${Object.entries(R.stats).map(([s,n])=>`<tr><th>${cap1(n)}${['crit','block'].includes(s)?' (%)':''}</th>${num('base',s)}${b?num('plus',s)+num('color',s):''}</tr>`).join('')}</tbody></table></div><p class="sub">Lehet tizedes és mínusz is, például −1 vagy 0,2. A két növekedés a játék szabályos fejlődésén felül jár. Senki sem blokkolhat ${R.blockMax}% fölött.</p>
 ${b?`<h4>Ennyi lesz belőle</h4><div class="chips">${Object.entries(R.stats).map(([s,n])=>`<button class="chip ${s===devStat?'on':''}" data-stat="${s}" onclick="devStat='${s}';devTable()">${n}</button>`).join('')}</div><div id="devtable" class="table-wrap"></div>`:''}
 <label class="field">Leírás (ezt a játékosok is látják)<textarea id="it_text" maxlength="600" ${off}>${esc(x.text)}</textarea></label>
 ${edit?`<label class="field code-note">A kódba (csak te látod)<textarea id="it_note" maxlength="2000" placeholder="Például: a kritikus találathoz adjon 0,2%-ot, a blokkoláshoz 0,1%-ot, és minden fejlődésnél legyen −1 erő">${esc(S.itemNotes?.[k]||'')}</textarea></label><p class="sub">Ide írd, amit a számmezőkkel nem tudsz megadni. A játékra magától nem hat: a fejlesztés közben kerül be, amikor szólsz, hogy „dolgozd be”.</p><div class="btnrow"><button class="primary" onclick="saveItemSheet('${k}')">Mentés</button><button onclick="ask('Visszaállítod az eredeti értékeket?','A számok és a leírás visszaállnak, az „A kódba” szöveg megmarad.','Visszaállítás',()=>doAct('save_item_sheet',{item:'${k}',reset:1}))">Eredeti értékek</button></div>`:''}`;
 devTable()
}
const devNum=id=>{const v=parseFloat(($(id)?.value||'0').replace(',','.').replace('−','-'));return Number.isFinite(v)?v:0};
const devSheet=()=>Object.fromEntries(['base','plus','color'].map(p=>[p,Object.fromEntries(Object.keys(S.rules.smith.stats).map(s=>[s,devNum(`#it_${p}_${s}`)]))]));
/** Gépelés közben is mutatja, mennyi lesz a kiválasztott tulajdonság minden színnél és szintnél. */
function devTable(){
 const box=$('#devtable');if(!box)return;const R=S.rules.smith,x=devSheet();document.querySelectorAll('[data-stat]').forEach(b=>b.classList.toggle('on',b.dataset.stat===devStat));
 box.innerHTML=`<table class="deeds dev-grid"><thead><tr><th></th>${[0,1,2,3,4,5].map(n=>`<th>+${n}</th>`).join('')}</tr></thead><tbody>${['',...Object.keys(R.colors)].map(c=>`<tr><th>${cap1(colorName(c))}</th>${[0,1,2,3,4,5].map(n=>`<td>${dec(gearStats(devItem,c,n,x)[devStat])}</td>`).join('')}</tr>`).join('')}</tbody></table>`
}
function saveItemSheet(k){const x=devSheet(),d={item:k,text:$('#it_text').value,note:$('#it_note').value};for(const [p,l] of Object.entries(x))for(const [s,v] of Object.entries(l))d[`${p}_${s}`]=v;return doAct('save_item_sheet',d)}function animalEdit(id){
 const a=S.animals.find(x=>+x.id===id)||{slug:'',name:'',attack:3,defense:2,hp:20,agility:3,experience:5};
 $('#devdetail').innerHTML=`<h3>${id?'Állat adatai':'Új állat'}</h3><div class="grid">${id?'':devField('animal_slug','Azonosító (pl. bear)',a.slug)}${devField('animal_name','Név',a.name)}${devField('animal_attack','Támadás',a.attack,'number')}${devField('animal_defense','Védelem közelharc ellen',a.defense,'number')}${devField('animal_ranged','Védelem lövés ellen',a.ranged_defense??2,'number')}${devField('animal_hp','Életerő',a.hp,'number')}${devField('animal_agility','Fürgeség',a.agility,'number')}${devField('animal_xp','Jutalom XP',a.experience,'number')}</div><p class="sub">Győzelemkor a legyőzött állatok XP-jén a szakasz osztozik: aki többet harcolt, többet kap.</p><button class="primary" onclick="saveAnimal(${id})">Mentés</button>`
}
const saveAnimal=id=>doAct('save_animal',{id,slug:$('#animal_slug')?.value||'',name:$('#animal_name').value,attack:$('#animal_attack').value,defense:$('#animal_defense').value,ranged_defense:$('#animal_ranged').value,hp:$('#animal_hp').value,agility:$('#animal_agility').value,experience:$('#animal_xp').value});

// [VILÁGTÉRKÉP] A Római Birodalom hatszögrácsa döntött, perspektivikus nézetben. A grafika: assets/world-map.js.
// A dőlés és az elforgatás itt állítható: MAP_TILT a függőleges rövidülés (1 = felülnézet, kisebb = laposabb rálátás),
// MAP_DEPTH a távlat ereje (kisebb = erősebb). A partvonal, a provinciák és a terep: auth/lib/game-gallia.php.
const MAP_TILT=.72,MAP_DEPTH=4,MAP_YAW=<?= json_encode(GAME_GALLIA_YAW) ?>*Math.PI/180,LAT_SCALE=<?= json_encode(GAME_GALLIA_KM_PER_UNIT / 111.32) ?>;
const PROVINCES=<?= json_encode(array_map(static fn (array $p): string => $p[0], game_empire_provinces()), JSON_UNESCAPED_UNICODE) ?>;
WorldMap.load(<?= json_encode(game_gallia_rows()) ?>,<?= json_encode(game_empire_runs()) ?>);
const HEX=18,TERRAIN={plains:['Zöld mező','#6f8a4a'],forest:['Erdő','#2f5a38'],mountain:['Hegy','#73746e'],garrison:['Helyőrség','#8f6238']};
// A települések képe és neve: tábor, nagyváros, Róma.
const PLACE_KINDS={fort:['Helyőrség','garrison'],city:['Város','city'],capital:['A birodalom fővárosa','capital']},placeKind=c=>PLACE_KINDS[c?.kind]||PLACE_KINDS.fort,known=c=>+c?.discovered===1;
// mapView.x, mapView.y: a kamera eltolása a helyőrségtől a talaj síkján.
let mapView={zoom:2.1,x:0,y:0},mapSelected=null,mapHover=null,drawMap=()=>{},mapGround=()=>({x:0,y:0});
const mapImage=f=>{const i=new Image();i.onload=()=>drawMap();i.src=asset(f);return i},campImage=mapImage('camp_map.webp');
// A többi helyőrség kétféle erőd; a hexa helye dönti el, melyik, így mindig ugyanaz marad.
const FORTS=['fort_timber.webp','fort_stone.webp'],fortImages=FORTS.map(mapImage),fortKind=(q,r)=>Math.abs(Math.imul(+q,73856093)^Math.imul(+r,19349663))%7%2;
// Hegyi bejáratok és kikötők képe a térképen.
const SITE_ART={cave:'site_cave.svg',harbour:'site_harbour.svg',camp:'site_camp.svg',depot:'site_depot.svg'},isCamp=c=>!!S.raid.camp&&+c.q===S.raid.camp.q&&+c.r===S.raid.camp.r,siteOf=c=>isCamp(c)?'camp':isDepot(c)?'depot':c.site,siteImages=Object.fromEntries(Object.entries(SITE_ART).map(([k,f])=>{const i=new Image();i.onload=()=>drawMap();i.src=asset(f);return [k,i]}));
const hexDistance=(a,b)=>Math.max(Math.abs(a.q-b.q),Math.abs(a.r-b.r),Math.abs(a.q+a.r-b.q-b.r));
/** A helyőrség összefüggő területének és a közvetlen szomszédságának hexái; ugyanaz a szabály, mint a szerveren (game_home_ground). A hírből ismert, távoli helyek körül nincs mit felderíteni. */
let edgeOf=null,edgeSet=null;
function homeEdge(){
 if(edgeOf===S.mapCells)return edgeSet;const open=new Set(S.mapCells.filter(c=>+c.discovered===1).map(c=>`${c.q},${c.r}`)),home=S.mapCells.find(c=>+c.is_home===1),next=[`${home.q},${home.r}`],done=new Set(next);
 while(next.length){const k=next.pop();if(!open.has(k))continue;const [q,r]=k.split(',').map(Number);for(const n of neighbours(q,r))if(!done.has(n)){done.add(n);next.push(n)}}
 edgeOf=S.mapCells;return edgeSet=done
}
const neighbours=(q,r)=>[[1,0],[-1,0],[0,1],[0,-1],[1,-1],[-1,1]].map(([a,b])=>`${q+a},${r+b}`);
const clampZoom=z=>Math.max(.13,Math.min(4.2,z));
// A kamera a birodalom fölött marad.
const clampPan=()=>{mapView.x=Math.max(-50*HEX,Math.min(172*HEX,mapView.x));mapView.y=Math.max(-45*HEX,Math.min(130*HEX,mapView.y))};
let mapCells=new Map(),mapHome={q:50,r:50};
/** Játszható hexa: a birodalom szárazföldje, vagy amit a játékos már ismer. */
const inGrid=(q,r)=>WorldMap.province(q,r)>0||mapCells.has(`${q},${r}`);
const isSea=(q,r)=>+mapCells.get(`${q},${r}`)?.discovered!==1&&!WorldMap.isLand(q,r);
const provinceName=(q,r)=>PROVINCES[WorldMap.province(q,r)]||'';
/** Provincianevek helye: a provincia közepéhez legközelebbi saját hexa. */
let provinceLabels=null;
function labelSpots(){
 if(provinceLabels)return provinceLabels;const all={};
 for(let r=-30;r<170;r++)for(let q=-60;q<200;q++){const id=WorldMap.province(q,r);if(id)(all[id]||=[]).push([q,r])}
 return provinceLabels=Object.entries(all).map(([id,list])=>{const n=list.length,mq=list.reduce((s,h)=>s+h[0],0)/n,mr=list.reduce((s,h)=>s+h[1],0)/n,far=([q,r])=>(q-mq)**2+(r-mr)**2+(q-mq)*(r-mr);let best=list[0];for(const h of list)if(far(h)<far(best))best=h;return {name:PROVINCES[id],q:best[0],r:best[1],span:Math.sqrt(n)}}).sort((a,b)=>b.span-a.span);
}
function map2(){
 mapCells=new Map(S.mapCells.map(h=>[`${h.q},${h.r}`,h]));mapHome=S.mapCells.find(h=>+h.is_home===1)||mapHome;
 view('Világtérkép',`<div class="panel"><div class="map-toolbar"><button onclick="zoomMap(1.25)" aria-label="Nagyítás">+</button><button onclick="zoomMap(.8)" aria-label="Kicsinyítés">−</button><button onclick="mapView={zoom:2.1,x:0,y:0};drawMap()">Haza</button><button onclick="mapView={zoom:.2,x:62*HEX,y:36*HEX};fitEmpire()">Birodalom</button>${S.mapAdmin?'<span class="pill">Admin nézet: minden hexa látható és szerkeszthető</span>':''}<span class="sub">Húzd a mozgatáshoz, kattints egy hexára a teendőkért.</span></div><div class="map-layout"><div><div class="map-frame"><canvas id="map" class="map-canvas" aria-label="A Római Birodalom hatszögű térképe"></canvas></div><div class="map-legend">${Object.values(TERRAIN).map(([n,c])=>`<span><i style="background:${c}"></i>${n}</span>`).join('')}<span><i style="background:#b5502f"></i>Város</span><span><i style="background:#1f5570"></i>Tenger</span><span><i style="background:#b8371f;border-color:#f5d050"></i>Felfedezett terület határa</span><span><i style="background:#f7e6ad"></i>Provinciahatár</span><span><i style="background:#781a45;border-color:#edbd54"></i>A birodalom határa</span></div></div><aside class="stack"><section id="mapAction" class="card"></section><section class="card"><h3>Úton lévő szakaszok</h3>${S.mapExpeditions.length?S.mapExpeditions.map(e=>`<p class="sub"><b>${esc(squadName(e.squad))}</b><br>${e.status==='returning'?'Hazafelé':`A hexa feltárul: ${timer(e.arrival_at)}`} · hazaér: ${timer(e.return_at)}</p>`).join(''):'<p class="sub">Most egy szakasz sem felderít.</p>'}</section></aside></div></div>`);
 setupMap();mapPanel();drawMenu()
}
function setupMap(){
 const canvas=$('#map'),ctx=canvas.getContext('2d'),cosY=Math.cos(MAP_YAW),sinY=Math.sin(MAP_YAW),lean=Math.sqrt(1-MAP_TILT*MAP_TILT);
 const h0={x:Math.sqrt(3)*HEX*(+mapHome.q+mapHome.r/2),y:1.5*HEX*mapHome.r};
 const frontier=new Set([...homeEdge()].filter(k=>{const [q,r]=k.split(',').map(Number);return inGrid(q,r)&&!(S.mapAdmin?mapCells.has(k):known(mapCells.get(k)))&&!isSea(q,r)})),expeditions=new Map(S.mapExpeditions.map(e=>[`${e.q},${e.r}`,e])),crews=new Set(S.workCrews.map(w=>`${w.q},${w.r}`));
 // A talaj egy pontja -> képernyő. Az s a méretarány: a távolabbi hexák kisebbek.
 let vw=canvas.clientWidth,vh=canvas.clientHeight;
 const project=(wx,wy)=>{const dx=wx-h0.x,dy=wy-h0.y,u=(dx*cosY-dy*sinY-mapView.x)*mapView.zoom,v=(dx*sinY+dy*cosY-mapView.y)*mapView.zoom,d=MAP_DEPTH*vh,s=d/Math.max(d*.2,d-v*lean);return {x:vw/2+u*s,y:vh/2+v*MAP_TILT*s,s}};
 const center=(q,r)=>[Math.sqrt(3)*HEX*(q+r/2),1.5*HEX*r],screen=(q,r)=>project(...center(q,r));
 // Képernyő (a vászon közepétől mérve) -> a talaj pontja a kamerához képest elforgatott síkon.
 mapGround=(cx,cy)=>{const d=MAP_DEPTH*canvas.clientHeight,v=cy*d/(d*MAP_TILT+cy*lean),s=d/(d-v*lean);return {x:mapView.x+cx/s/mapView.zoom,y:mapView.y+v/mapView.zoom}};
 const axial=g=>{const x=g.x*cosY+g.y*sinY+h0.x,y=g.y*cosY-g.x*sinY+h0.y,r=y/(1.5*HEX);return {q:x/(Math.sqrt(3)*HEX)-r/2,r}};
 const CORNERS=[...Array(6)].map((_,i)=>{const a=Math.PI/3*i-Math.PI/6;return [HEX*Math.cos(a),HEX*Math.sin(a)]});
 const outline=(q,r,size=1,drop=0)=>{const [wx,wy]=center(q,r);CORNERS.forEach(([a,b],i)=>{const p=project(wx+a*size,wy+b*size);i?ctx.lineTo(p.x,p.y+drop*p.s):ctx.moveTo(p.x,p.y+drop*p.s)});ctx.closePath()},hex=(...a)=>{ctx.beginPath();outline(...a)};
 const painted=WorldMap.ground.update(S.mapCells,frontier);if(painted)canvas.before(WorldMap.ground.canvas);
 /** Tartalék WebGL2 nélküli böngészőkhöz: egyszínű hexák. */
 const flatGround=(W,H,R)=>{
  const view=[[-1,-1],[1,-1],[-1,1],[1,1]].map(([a,b])=>axial(mapGround(a*(W/2+R),b*(H/2+R)))),r0=Math.floor(Math.min(...view.map(p=>p.r))),r1=Math.ceil(Math.max(...view.map(p=>p.r))),col=view.map(p=>p.q+p.r/2),c0=Math.min(...col),c1=Math.max(...col),groups={};
  for(let r=r0;r<=r1;r++)for(let q=Math.floor(c0-r/2);q<=c1-r/2+1;q++){const p=screen(q,r),m=R*p.s;if(p.x<-m||p.y<-m||p.x>W+m||p.y>H+m)continue;const key=`${q},${r}`,c=mapCells.get(key),fill=isSea(q,r)?'#1f5570':c?TERRAIN[c.terrain][1]:frontier.has(key)?'#5d6b4c':inGrid(q,r)?['#46523f','#4d4a3a','#3f4f4a','#524a42'][WorldMap.province(q,r)%4]:'#1c2222';(groups[fill]||=[]).push([q,r])}
  ctx.lineWidth=Math.max(.5,mapView.zoom*.5);ctx.strokeStyle='#c5b88d44';for(const fill in groups){ctx.fillStyle=fill;for(let i=0;i<groups[fill].length;i+=12){ctx.beginPath();for(const [q,r] of groups[fill].slice(i,i+12))outline(q,r);ctx.fill();if(R>7)ctx.stroke()}}
 };
 drawMap=()=>{
  if(!canvas.isConnected)return;const dpr=Math.min(2,window.devicePixelRatio||1),W=vw=canvas.clientWidth,H=vh=canvas.clientHeight;if(canvas.width!==Math.round(W*dpr)||canvas.height!==Math.round(H*dpr)){canvas.width=Math.round(W*dpr);canvas.height=Math.round(H*dpr)}
  ctx.setTransform(dpr,0,0,dpr,0,0);ctx.imageSmoothingQuality='high';ctx.clearRect(0,0,W,H);const R=HEX*mapView.zoom;
  const drawn=painted&&WorldMap.ground.draw({width:W,height:H,dpr,x:mapView.x/HEX,y:mapView.y/HEX,px:R,dist:MAP_DEPTH*H,tilt:MAP_TILT,lean,cos:cosY,sin:sinY,home:[h0.x/HEX,h0.y/HEX],latScale:LAT_SCALE});
  if(!drawn)flatGround(W,H,R);
  // Figurák: csak az ismert és a felderíthető hexákon.
  const tiles=[],add=(q,r,c)=>{const p=screen(q,r),m=R*p.s;if(p.x>-m*1.4&&p.y>-m*1.4&&p.x<W+m*1.4&&p.y<H+m*1.6)tiles.push({q,r,c,p,key:`${q},${r}`})};
  for(const c of mapCells.values())add(+c.q,+c.r,c);for(const k of frontier)if(!mapCells.has(k)){const [q,r]=k.split(',').map(Number);add(q,r)}
  tiles.sort((a,b)=>a.p.y-b.p.y);
  const mark=(h,color,width)=>{if(!h)return;hex(h.q,h.r,.95);ctx.strokeStyle=color;ctx.lineWidth=width;ctx.stroke()};mark(mapHover,'#f4d18499',2);mark(mapSelected,'#ffe6a5',3);
  // Az erdők, hegyek és épületek állva, hátulról előre haladva kerülnek a megdöntött talajra.
  for(const {q,r,key,p,c} of tiles){const m=R*p.s;
   if(c&&+c.is_home===1&&campImage.naturalWidth){const w=m*1.72,h=w*campImage.naturalHeight/campImage.naturalWidth;ctx.drawImage(campImage,p.x-w/2,p.y-h*.54,w,h)}
   else if(c&&m>5&&c.terrain==='garrison'&&placeKind(c)===PLACE_KINDS.fort&&fortImages[fortKind(q,r)].naturalWidth){const i=fortImages[fortKind(q,r)],w=m*1.6,h=w*i.naturalHeight/i.naturalWidth;ctx.globalAlpha=known(c)?1:.55;ctx.drawImage(i,p.x-w/2,p.y-h*.56,w,h);ctx.globalAlpha=1}
   else if(c&&c.kind==='capital')WorldMap.sprite(ctx,'capital',p.x,p.y,Math.max(12,m*1.45),q,r,dpr);
   else if(c&&m>5){ctx.globalAlpha=known(c)?1:.55;if(c.terrain!=='plains'||(q*5+r*3)%4===0)WorldMap.sprite(ctx,c.terrain==='garrison'?placeKind(c)[1]:c.terrain,p.x,p.y,m*(c.terrain==='garrison'?1.08:1),q,r,dpr);ctx.globalAlpha=1}
   else if(!c&&m>16){ctx.font=`bold ${m*.5}px Georgia`;ctx.textAlign='center';ctx.textBaseline='middle';ctx.fillStyle='#0009';ctx.fillText('?',p.x+1,p.y+1.5);ctx.fillStyle='#f3e9c8';ctx.fillText('?',p.x,p.y)}
   const site=known(c)&&siteImages[siteOf(c)];if(site?.naturalWidth&&m>7){const w=m*1.15;ctx.drawImage(site,p.x-w/2,p.y-w*.42,w,w*.8)}
   if(crews.has(key)&&m>7){ctx.beginPath();ctx.ellipse(p.x,p.y,m*.66,m*.66*MAP_TILT,0,0,7);ctx.strokeStyle='#b8e07a';ctx.lineWidth=3;ctx.stroke()}
   if(expeditions.has(key)){ctx.beginPath();ctx.ellipse(p.x,p.y,m*.62,m*.62*MAP_TILT,0,0,7);ctx.strokeStyle='#ffd27a';ctx.lineWidth=3;ctx.setLineDash([6,4]);ctx.stroke();ctx.setLineDash([])}}
  // Provincianevek: a provincia méretéhez igazodó, ritkított betűk.
  ctx.textAlign='center';ctx.textBaseline='middle';ctx.lineJoin='round';
  // Kikötőre és hegyi bejáratra nem kerül felirat.
  const placed=tiles.filter(t=>known(t.c)&&SITE_ART[siteOf(t.c)]).map(({p})=>({x:p.x,y:p.y,half:R*p.s*.5,high:R*p.s*.8}));for(const l of labelSpots()){const p=screen(l.q,l.r),name=l.name.toUpperCase();if(p.x<-200||p.y<-40||p.x>W+200||p.y>H+40)continue;
   // Távolról a hosszú név két sorba törik.
   const width=l.span*1.35*R*p.s/.86,cut=name.indexOf(' '),rows=width/name.length<11&&cut>0?[name.slice(0,cut),name.slice(cut+1)]:[name],fit=width/Math.max(...rows.map(t=>t.length));if(fit<4.6)continue;
   const size=Math.max(9,Math.min(21,fit)),y=p.y+(R>24?R*.9*p.s:0),high=size*1.1*rows.length;ctx.font=`600 ${size}px Georgia`;ctx.letterSpacing=`${size*.12}px`;
   const half=Math.max(...rows.map(t=>ctx.measureText(t).width))/2+3;if(placed.some(b=>Math.abs(b.x-p.x)<b.half+half&&Math.abs(b.y-y)<(b.high+high)/2))continue;placed.push({x:p.x,y,half,high});
   ctx.globalAlpha=R>30?.75:.95;ctx.strokeStyle='#1a120acc';ctx.lineWidth=size*.22;ctx.fillStyle='#fbefcb';rows.forEach((t,i)=>{const ty=y+(i-(rows.length-1)/2)*size*1.1;ctx.strokeText(t,p.x,ty);ctx.fillText(t,p.x,ty)});ctx.globalAlpha=1}
  ctx.letterSpacing='0px';
  ctx.textAlign='center';ctx.textBaseline='middle';for(const {c,p} of tiles)if(c&&c.terrain==='garrison'&&(c.kind==='capital'||R>24&&(known(c)||S.mapAdmin))){ctx.font=c.kind==='capital'?'bold 14px Georgia':'bold 12px Arial';const t=c.kind==='capital'?'★ RÓMA':c.place_name||c.npc_name,w=ctx.measureText(t).width+10,y=p.y+(c.kind==='capital'?Math.max(10,R*p.s*.95):R*p.s*.5);ctx.fillStyle='#10171dd9';ctx.fillRect(p.x-w/2,y,w,18);ctx.fillStyle=c.kind==='capital'?'#ffd766':'#f3deb0';ctx.fillText(t,p.x,y+9)}
 };
 const fromCenter=e=>{const b=canvas.getBoundingClientRect(),k=canvas.clientWidth/b.width;return [(e.clientX-b.left)*k-canvas.clientWidth/2,(e.clientY-b.top)*k-canvas.clientHeight/2]};
 const hexAt=e=>{const {q:qf,r:rf}=axial(mapGround(...fromCenter(e)));let q=Math.round(qf),r=Math.round(rf);const s=Math.round(-qf-rf),dq=Math.abs(q-qf),dr=Math.abs(r-rf),ds=Math.abs(s+qf+rf);if(dq>dr&&dq>ds)q=-r-s;else if(dr>ds)r=-q-s;return {q,r}};
 const fingers=new Map();let drag=null,moved=false,pinch=0;
 canvas.onpointerdown=e=>{canvas.setPointerCapture(e.pointerId);fingers.set(e.pointerId,e);drag={ground:mapGround(...fromCenter(e)),sx:e.clientX,sy:e.clientY};if(fingers.size===1)moved=false;pinch=0};
 canvas.onpointermove=e=>{if(fingers.has(e.pointerId))fingers.set(e.pointerId,e);
  if(fingers.size===2){const [a,b]=[...fingers.values()],d=Math.hypot(a.clientX-b.clientX,a.clientY-b.clientY);if(pinch)zoomMap(d/pinch);pinch=d;moved=true;return}
  if(drag&&fingers.size){if(Math.hypot(e.clientX-drag.sx,e.clientY-drag.sy)>5)moved=true;if(moved){if(mapMenu)closeMapMenu();const g=mapGround(...fromCenter(e));mapView.x+=drag.ground.x-g.x;mapView.y+=drag.ground.y-g.y;clampPan();drawMap()}return}
  const h=hexAt(e);if(mapHover?.q!==h.q||mapHover?.r!==h.r){mapHover=h;const c=mapCells.get(`${h.q},${h.r}`);const prov=provinceName(h.q,h.r);canvas.title=isSea(h.q,h.r)?'Tenger':(c?(c.place_name||TERRAIN[c.terrain][0])+(c.modern_name?` (ma ${c.modern_name})`:''):prov?'Felfedezetlen terület':'Barbaricum')+(prov?' · '+prov:'');drawMap()}};
 canvas.onpointerup=canvas.onpointercancel=e=>{fingers.delete(e.pointerId);pinch=0;if(fingers.size)return void(drag=null);if(drag&&!moved&&e.type==='pointerup'){const h=hexAt(e);if(h){mapSelected=h;drawMap();mapPanel();openMapMenu(h,e)}}drag=null};
 canvas.onpointerleave=()=>{mapHover=null;drawMap()};
 canvas.onwheel=e=>{e.preventDefault();zoomMap(e.deltaY<0?1.12:.89,...fromCenter(e))};
 drawMap()
}
/** Az egész birodalom a képernyőre fér. */
function fitEmpire(){const c=$('#map');if(c)mapView.zoom=clampZoom(Math.min(c.clientWidth/(238*HEX),c.clientHeight/(178*HEX*MAP_TILT)));clampPan();drawMap()}
function zoomMap(f,cx=0,cy=0){if(mapMenu)closeMapMenu();const a=mapGround(cx,cy);mapView.zoom=clampZoom(mapView.zoom*f);const b=mapGround(cx,cy);mapView.x+=a.x-b.x;mapView.y+=a.y-b.y;clampPan();drawMap()}
const workAt=c=>S.workCrews.find(x=>+x.q===+c.q&&+x.r===+c.r),homeDistance=h=>hexDistance(h,{q:+mapHome.q,r:+mapHome.r});
const hexName=c=>esc(c.place_name||{cave:'Hegyi bejárat',harbour:'Kikötő'}[c.site]||TERRAIN[c.terrain][0]);
/** Mit lehet tudni a hexáról: ugyanez a leírás látszik a menüben és a jobb oldali lapon. */
function hexInfo(h){
 const c=mapCells.get(`${h.q},${h.r}`),home=+c?.is_home===1,prov=esc(provinceName(h.q,h.r));
 if(isSea(h.q,h.r))return {title:'Tenger',text:'Nyílt víz. Szakaszaid csak a szárazföldet tudják felderíteni.'};
 if(!inGrid(h.q,h.r))return {title:'Barbaricum',text:'A birodalom határán túli föld. Ide nem küldhetsz szakaszt.'};
 if(c&&(known(c)||home)){
  const w=workAt(c),far=homeDistance(c),text=home?'A saját helyőrséged központja.':c.terrain==='garrison'?`${c.modern_name?`Mai neve: ${esc(c.modern_name)}. `:''}${c.kind==='fort'?'Parancsnok':'Elöljáró'}: ${esc(c.commander_name||'Ismeretlen')} · ${+c.troop_count||0} katona`:c.terrain==='forest'?'Fát, rőzsét és tapasztalatot hozhattok innen.':c.terrain==='mountain'?c.site==='cave'?'Ismeritek a mélyére vezető bejáratot is: a legveszélyesebb út végén ametisztet vagy rubint találhattok. A járatokban goblinok és orkok élnek.':'Három út vezet a járataiba, de goblinok és orkok élnek bennük. Bányászni is lehet itt.':c.site==='harbour'?'Halászok és kereskedők kikötője.':far===1?'Termőföld a helyőrség mellett. Az itt dolgozó katonák ellátmányt termelnek.':'Füves mező. Művelni csak a helyőrség melletti földeket lehet.';
  return {c,home,open:true,prov:(c.kind&&!home?placeKind(c)[0]+(prov?' · ':''):'')+prov,title:isCamp(c)?'A betörők tábora':hexName(c),text:(isCamp(c)?campText():text)+(isDepot(c)?` <b>Előretolt raktár: ${S.rules.army.supply.depot} hexán belül ellátja a szakaszokat.</b>`:'')+(w?` <b>${w.men} katona ${{mine:'bányászik itt',wood:'vág fát itt',camp:'innen tart hazafelé'}[w.kind]||'dolgozik itt'}, hazaér ${timer(w.return_at)} múlva.</b>`:''),work:w}}
 const exp=S.mapExpeditions.find(e=>+e.q===h.q&&+e.r===h.r),goal=c?.kind==='capital';if(exp)return {prov,title:'Felderítés alatt',text:`${esc(squadName(exp.squad))} úton van. A hexa ${timer(exp.arrival_at)} múlva tárul fel.`};
 if(!homeEdge().has(`${h.q},${h.r}`))return {prov,title:goal?'Róma':'Felfedezetlen terület',text:(goal?'A birodalom fővárosa. Az odavezető utat hexáról hexára neked kell felderítened. ':'')+'Ide még nem vezet út: csak olyan hexát lehet felderíteni, amely a helyőrségtől összefüggően felderített területetek mellett van.'};
 const near=S.treaties.some(t=>{const g=t.kind==='passage'&&S.relations.find(r=>+r.id===+t.relation_id);return g&&hexDistance({q:+g.q,r:+g.r},h)<=S.rules.passageRange}),full=12+Math.max(0,homeDistance(h)-3),hours=near?Math.ceil(full*2/3):full;return {prov,title:'Felderítetlen terület',explore:hours,text:`Odaút: ${hours} óra. A szakasz ${2*hours} óra múlva ér haza, és tapasztalatot is szerez.${near?' <b class="good">Átvonulási szerződéssel harmadával gyorsabb.</b>':''}`}
}

// [TÉRKÉPMENÜ] Kattintásra az egérnél nyílik: előbb a teendő, aztán az alakulat, úton a lovak is.
let mapMenu=null;
function openMapMenu(h,e){const cell=mapCells.get(`${h.q},${h.r}`),post=cell?.terrain==='garrison'&&+cell.is_home!==1&&S.relations.find(r=>+r.q===h.q&&+r.r===h.r);if(post){closeMapMenu();return void garrisonSheet(+post.id)}const b=$('.map-layout').getBoundingClientRect();mapMenu={q:h.q,r:h.r,x:e.clientX-b.left,y:e.clientY-b.top,step:'',squad:null,men:[],horses:[]};drawMenu()}
function closeMapMenu(){mapMenu=null;$('.map-menu')?.remove()}
const itemMark=slug=>`<img src="${asset(itemBySlug(slug).image)}" alt="">`;
const menuStep=(step,extra={})=>{Object.assign(mapMenu,{step},extra);drawMenu()};
const toggleIn=(list,id,max)=>list.includes(id)?list.filter(x=>x!==id):[...list,id].slice(-max);
function menuBody(){
 const m=mapMenu,i=hexInfo(m),c=i.c,R=S.rules,noCsp=+S.state.csp<1,opt=(title,sub,action,off=false,mark='›',look='')=>`<button class="opt ${look}" onclick="${action}" ${off?'disabled':''}><span><b>${title}</b>${sub?`<small>${sub}</small>`:''}</span><em>${mark}</em></button>`;
 const back=`<div class="btnrow"><button class="small" onclick="menuStep('')">‹ Vissza</button></div>`,scout=q=>{const men=squadMen(q.squad),own=ownHorses(men);return `${own?` · ${own} lovas`:''} · ${Math.max(1,Math.ceil(+(i.explore*(1-R.mounted.scout*own/Math.max(1,men.length))).toFixed(3)))} óra`},squads=(action,none='Most nincs itthon legalább négyfős, bevethető szakasz.')=>readySquads().map(q=>`<button class="opt ${m.squad===+q.squad?'on':''}" onclick="${action(+q.squad)}" ${noCsp&&m.step!=='explore'?'disabled':''}><span><b>${esc(q.name)}</b><small>${q.available_count} katona${m.step==='explore'?scout(q):''}</small></span><em>${squadPower(q.squad)}</em></button>`).join('')||`<p class="sub">${none}</p>`;
 const head=(title,text)=>`<h3>${title}</h3><p class="sub">${text}</p>`,low=noCsp?`<p class="sub bad">Elfogyott a CSP. ${nextCsp()}</p>`:'';
 if(m.step==='explore'&&i.explore)return head('Melyik szakasz menjen?',i.text)+`<div class="opts">${squads(n=>`sendFromMap('map_explore',{q:${m.q},r:${m.r},squad:${n}})`)}</div>${back}`;
 if(['wood','mine'].includes(m.step)&&c?.terrain===(m.step==='wood'?'forest':'mountain')&&!i.work)return crewMenu(m,head,low);
 if(m.step==='depot'&&c&&!isDepot(c)){const L=S.rules.army.supply,job=`depot:${m.q}:${m.r}`,ok=fromStore(job,Object.entries(L.items).every(([k,n])=>+itemBySlug(k).qty>=n));return head('Előretolt raktár',`A tábortól messze a szakaszok hexánként ${Math.round(L.step*100)}%-ot gyengülnek. A raktár ${L.depot} hexán belül megszünteti ezt. Legfeljebb ${L.max} lehet.`)+`<div class="needs">${freeJob(job)?'<span class="need ok">Admin módban ingyenes</span>':paidFor(job)?'<span class="need ok">✓ az anyag már kifizetve</span>':needChips(L.items,0)}</div>${stepButton(job,L.csp,'Építés',`buildDepot(${m.q},${m.r})`,!ok,true)}<div class="btnrow"><button class="small" onclick="menuStep('')">‹ Vissza</button><button class="small" onclick="supplyInfo()">Mi az ellátás?</button></div>${low}`}
 if(m.step==='camp'&&c&&isCamp(c)&&!i.work)return campMenu(m,head,low);
 if(m.step==='field'&&!i.work){const men=roadSoldiers();return head('Ki dolgozzon a földön?',`${S.season.name} van: egy vagy két katona ${S.season.hours} óra alatt fejenként ${S.season.yield} láda ellátmányt termel. A földműves eggyel többet.`)+`<div class="opts men">${men.map(s=>`<button class="opt ${m.men.includes(+s.id)?'on':''}" aria-pressed="${m.men.includes(+s.id)}" onclick="menuStep('field',{men:toggleIn(mapMenu.men,${s.id},${R.field.crew})})"><span><b>${esc(s.name)}</b><small>${esc(squadName(s.squad))}</small></span><em>${m.men.includes(+s.id)?'✓':''}</em></button>`).join('')||'<p class="sub">Most nincs szabad katona itthon.</p>'}</div><div class="btnrow"><button class="small" onclick="menuStep('')">‹ Vissza</button><button class="small primary" onclick="sendFromMap('field_work',{q:${m.q},r:${m.r},soldiers:mapMenu.men.join(',')})" ${m.men.length&&!noCsp?'':'disabled'}>Munkára · ${R.field.csp} CSP</button></div>${low}`}
 if(m.step==='trip'&&i.open)return head('Ki induljon?',`<b>${esc(m.route.name)}</b> · ${m.route.label.toLowerCase()} · ${m.route.csp} állomás, egyenként 1 CSP. ${m.route.advice}`)+`<div class="opts">${squads(n=>`pickTripSquad(${n})`)}</div>${low}${back}`;
 if(m.step==='horses'&&i.open){const men=squadMen(m.squad),limit=horseRoom(men),own=ownHorses(men);return head('Visztek málhás lovat?',`${esc(squadName(m.squad))} indul${own?`, ${own} lovas a saját lován`:''}. Legfeljebb ${limit} málhás ló mehet; most ${findChance(own+m.horses.length)}% eséllyel találtok valamit állomásonként.`)+`<div class="opts men">${readyHorses().map(h=>`<button class="opt ${m.horses.includes(+h.id)?'on':''}" aria-pressed="${m.horses.includes(+h.id)}" onclick="menuStep('horses',{horses:toggleIn(mapMenu.horses,${h.id},${limit})})">${horsePic(h)}<span><b>${esc(h.name)}</b><small>állapota ${h.condition}%</small></span><em>${m.horses.includes(+h.id)?'✓':''}</em></button>`).join('')}</div><div class="btnrow"><button class="small" onclick="menuStep('trip')">‹ Vissza</button><button class="small primary" onclick="goTrip()">${m.horses.length?'Indulás':'Indulás gyalog'}</button></div>`}
 if(m.step==='ally'&&i.open)return head('Hívtok valakit?',`Veszélyes ösvényre jó szomszéd is elkísér. A harcosai végig veletek harcolnak, a pénz ${Math.round(R.joint.theirs*100)}%-át viszik, és +${R.joint.relation} a kapcsolat, ha végigértek. Ha visszafordultok, ${String(R.joint.broken).replace('-','−')}.`)+`<div class="opts">${opt('Egyedül megyünk','','mapMenu.ally=0;startTrip()',false,'›','first')}${allies().slice(0,5).map(n=>opt(esc(n.name),`${n.trip} harcos · +${n.score} kapcsolat`,`mapMenu.ally=${n.id};startTrip()`)).join('')}</div><div class="btnrow"><button class="small" onclick="menuStep('trip')">‹ Vissza</button></div>`;
 const busyTrip=S.journey.status==='active'||S.encounters.length>0,trip=()=>busyTrip?[opt('Felderítőút folytatása',`${esc(S.route.name)} · ${S.journey.step}/${S.route.csp} állomás`,"go('forest')")]:[opt('Ösvények összehasonlítása',c.terrain==='mountain'?'Szörnyek, jutalmak, veszély képekkel':'Állatok, jutalmak, veszély képekkel',`openRoutes(${m.q},${m.r})`,false,'›','first'),...routesAt(m).map((x,n)=>opt(`${RISK(x)} ${esc(x.name)}`,x.wait?`${x.wait} nap múlva járható újra`:`${x.supply?`<span class="bad">ellátás −${x.supply}%</span> · `:''}${x.label} · ${x.csp} CSP · ${COIN} ${moneyRange(x.gold)}`,`menuStep('trip',{route:routesAt(mapMenu)[${n}]})`,x.wait>0))],list=[];
 if(i.explore)list.push(opt('Szakasz odaküldése',`${i.explore} óra oda, ugyanannyi vissza`,"menuStep('explore')"));
 if(i.home)list.push(opt('Belépés a helyőrségbe','',"go('camp')"));
 if(i.open&&isCamp(c)&&!i.work)list.push(opt('Rajtaütés a táboron',`${S.raid.camp.strength} barbár · ${R.camp.csp} CSP`,"menuStep('camp',{men:[]})",false,'⚔','first'));
 if(i.open&&!i.home){
  if(c.terrain==='forest'){list.push(...trip());if(!i.work&&!isCamp(c))list.push(opt('Favágás',`${R.woodcut.csp} CSP · farönköt hoznak`,"menuStep('wood',{men:[]})",false,itemMark('log'),'work'))}
  if(c.terrain==='mountain')list.push(...(shut('mountain')&&!busyTrip?[opt('A hegy mélye: zárva',`${S.commander.total}/${S.locks.mountain.xp} parancsnoki XP`,"lockInfo('mountain')",false,padlock,'first')]:trip()));
  if(c.terrain==='mountain'&&!i.work)list.push(opt('Bányászat',`${R.mine.csp} CSP · vasérc, faszén, néha drágakő`,"menuStep('mine',{men:[]})",false,itemMark('iron_ore'),'work'));
  if(c.terrain==='plains'&&homeDistance(c)===1&&!i.work&&!isCamp(c))list.push(opt('Földmunka',`${R.field.csp} CSP · ${S.season.hours} óra, fejenként ${S.season.yield} láda`,"menuStep('field',{men:[]})",false,itemMark('supplies'),'work'));
  if(c.terrain!=='garrison'&&!isCamp(c)&&(!shut('depot')||isDepot(c))){const L=S.rules.army.supply,job=`depot:${m.q}:${m.r}`,n=S.army.depots.length;list.push(isDepot(c)?opt('Raktár lebontása','Egy farönköt kaptok vissza',`dropDepot(${m.q},${m.r})`,false,'×','work'):opt(paidFor(job)?'Raktár építésének folytatása':'Előretolt raktár építése',paidFor(job)?`${paidFor(job)}/${L.csp} CSP befizetve`:n>=L.max?`Már megvan mind a ${L.max}. Előbb bontsatok le egyet.`:`${L.csp} CSP · erősebb szakaszok ${L.depot} hexán belül`,"menuStep('depot')",n>=L.max&&!paidFor(job),'▦','work'))}
  if(c.terrain==='garrison')list.push(opt('Adatlap és követ','Parancsnok, sereg, szerződések',`garrisonSheet(${S.relations.find(r=>+r.q===m.q&&+r.r===m.r)?.id||0})`))}
 return `${i.prov?`<p class="eyebrow">${i.prov}</p>`:''}<h3>${i.title}</h3><p class="sub">${i.text}</p>${list.length?`<div class="opts">${list.join('')}</div>`:''}`
}
function drawMenu(){
 const scroll=$('.map-menu .men')?.scrollTop||0;$('.map-menu')?.remove();const layout=$('.map-layout');if(!mapMenu||!layout)return;const box=document.createElement('div');box.className='map-menu';box.setAttribute('role','dialog');box.setAttribute('aria-label','Teendők ezen a hexán');
 box.innerHTML=`<button class="close" onclick="closeMapMenu()" aria-label="Bezárás">×</button>${menuBody()}`;layout.append(box);if(scroll&&$('.map-menu .men'))$('.map-menu .men').scrollTop=scroll;
 // A menü mindig a képernyőn marad: ha lent nem fér el, feljebb csúszik.
 const b=layout.getBoundingClientRect(),floor=innerHeight-(innerWidth<=760?80:12),low=floor-b.top-box.offsetHeight,high=$('header').getBoundingClientRect().bottom-b.top+6;
 box.style.left=Math.max(6,Math.min(mapMenu.x+12,b.width-box.offsetWidth-6))+'px';box.style.top=Math.max(high,Math.min(mapMenu.y+10,low))+'px'
}
/** Az építés menüje nyitva marad, amíg a raktár el nem készül. */
async function buildDepot(q,r){await doAct('depot_build',{q,r});if(!mapMenu)return;isDepot({q,r})?closeMapMenu():menuStep('depot')}
function dropDepot(q,r){closeMapMenu();ask('Lebontjátok a raktárat?','Egy farönköt kaptok vissza, és a környéke ellátás nélkül marad.','Lebontás',()=>doAct('depot_drop',{q,r}),true)}
function sendFromMap(action,data){closeMapMenu();return doAct(action,data)}
/** Favágás és bányászat: a hozam a létszámmal arányos. Egész szakaszokat és egyes embereket is ki lehet jelölni. */
function crewMenu(m,head,low){
 const wood=m.step==='wood',W=S.rules[wood?'woodcut':'mine'],men=roadSoldiers(),hours=W.hours+W.per_hex*Math.max(0,homeDistance(m)-1);m.men=m.men.filter(id=>men.some(s=>+s.id===id));
 const n=m.men.length,about=(x,word)=>x<=0?'':`${x<1?'legfeljebb 1':Math.floor(x)===Math.ceil(x)?x:`${Math.floor(x)}–${Math.ceil(x)}`} ${word}`,saw=wood?men.filter(s=>m.men.includes(+s.id)&&s.trait==='woodsman').length:0,f=+S.haul[wood?'wood':'ore'],r2=x=>Math.round(x*100)/100;
 const haul=wood?[about(r2((n+saw)*W.men*f),'farönk'),about(r2(n*W.twigs),'köteg rőzse')]:[about(r2(n*W.ore*f),'vasérc'),about(r2(n*W.coal*f),'faszén'),...[['gem','ametiszt'],['ruby','rubin']].map(([k,w])=>n*W[k]*f<1?`${Math.round(n*W[k]*f*100)}% eséllyel egy ${w}`:about(r2(n*W[k]*f),w))];
 const teams=S.squads.filter(q=>+q.squad).map(q=>[q,men.filter(s=>+s.squad===+q.squad).map(s=>+s.id)]).filter(([,l])=>l.length);
 return head(wood?'Kik vágjanak fát?':'Kik menjenek bányászni?',`Lassú munka: <b>${hours} óra</b>. Minél többen mennek, annál többet hoznak; legfeljebb ${W.crew} katona mehet.`)+`${teams.length?`<div class="btnrow squads-row">${teams.map(([q,l])=>{const all=l.every(id=>m.men.includes(id));return `<button class="small ${all?'primary':''}" aria-pressed="${all}" onclick="crewSquad(${q.squad})">${all?'✓ ':''}${esc(q.name)} (${l.length})</button>`}).join('')}</div>`:''}<div class="opts men">${men.map(s=>`<button class="opt ${m.men.includes(+s.id)?'on':''}" aria-pressed="${m.men.includes(+s.id)}" onclick="menuStep('${m.step}',{men:toggleIn(mapMenu.men,${s.id},${W.crew})})"><span><b>${esc(s.name)}</b><small>${esc(squadName(s.squad))}${wood&&s.trait==='woodsman'?' · favágó, kettő helyett dolgozik':''}</small></span><em>${m.men.includes(+s.id)?'✓':''}</em></button>`).join('')||'<p class="sub">Most nincs szabad katona itthon.</p>'}</div><p class="haul">${n?`<b>${n} katona</b> várhatóan ennyit hoz: <b class="good">${haul.filter(Boolean).join(', ')}</b>`:'Jelölj ki egy szakaszt vagy néhány embert.'}</p><div class="btnrow"><button class="small" onclick="menuStep('')">‹ Vissza</button><button class="small primary" onclick="sendFromMap('${wood?'wood_cut':'mine_work'}',{q:${m.q},r:${m.r},soldiers:mapMenu.men.join(',')})" ${n&&+S.state.csp>=W.csp?'':'disabled'}>${wood?'Fát vágni':'Bányába'} · ${W.csp} CSP</button></div>${low}`
}
/** Rajtaütés a betörők táborán: a kijelölt emberekkel azonnal látszik az esély. */
let campOdds={key:'',odds:null};
const campText=()=>{const c=S.raid.camp;return `${esc(c.tribe)}: ${c.strength} harcos gyűlt itt össze a visszavert betörés után. ${c.note} ${c.left?`${c.left} nap múlva továbbállnak.`:'Még ma továbbállnak.'}`};
const campGo=()=>openHexMenu({q:S.raid.camp.q,r:S.raid.camp.r},'camp');
async function askCampOdds(key){campOdds={key,odds:null};try{const r=await api('camp_odds',{soldiers:key});if(campOdds.key===key){campOdds.odds=r.odds;if(mapMenu?.step==='camp')drawMenu()}}catch(e){toast(e.message,true)}}
function campMenu(m,head,low){
 const C=S.rules.camp,c=S.raid.camp,men=roadSoldiers();m.men=m.men.filter(id=>men.some(s=>+s.id===id));const n=m.men.length,key=[...m.men].sort((a,b)=>a-b).join(',');if(n&&campOdds.key!==key)askCampOdds(key);
 const teams=S.squads.filter(q=>+q.squad).map(q=>[q,men.filter(s=>+s.squad===+q.squad).map(s=>+s.id)]).filter(([,l])=>l.length),o=n?campOdds.odds:null;
 return head('Kik törjenek rájuk?',`${c.strength} barbár van a táborban. ${c.note} Legfeljebb ${C.crew} katona mehet, és <b>${c.hours} óra</b> múlva érnek haza.`)+`${warband(c.foes,'small')}${teams.length?`<div class="btnrow squads-row">${teams.map(([q,l])=>{const all=l.every(id=>m.men.includes(id));return `<button class="small ${all?'primary':''}" aria-pressed="${all}" onclick="crewSquad(${q.squad})">${all?'✓ ':''}${esc(q.name)} (${l.length})</button>`}).join('')}</div>`:''}<div class="opts men">${men.map(s=>`<button class="opt ${m.men.includes(+s.id)?'on':''}" aria-pressed="${m.men.includes(+s.id)}" onclick="menuStep('camp',{men:toggleIn(mapMenu.men,${s.id},${C.crew})})"><span><b>${esc(s.name)}</b><small>${esc(squadName(s.squad))} · harcérték ${s.power}</small></span><em>${m.men.includes(+s.id)?'✓':''}</em></button>`).join('')||'<p class="sub">Most nincs szabad katona itthon.</p>'}</div><p class="haul">${!n?'Jelölj ki egy szakaszt vagy néhány embert.':o?`<b>${n} katona</b> · győzelmi esély: <b class="${o.chance<50?'bad':'good'}">${o.chance}%</b> · várhatóan ${String(o.down).replace('.',',')} esik el`:'Az esély számítása…'}</p>${o?fieldNote(o.field):''}<p class="sub">Győzelemért: ezüst minden elesettért, ellátmány, vasérc, ${C.fame} hírnév, és a következő betörés ${C.later} nappal később jön.</p><div class="btnrow"><button class="small" onclick="menuStep('')">‹ Vissza</button><button class="small primary" onclick="campAttack()" ${n&&+S.state.csp>=C.csp?'':'disabled'}>Támadás · ${C.csp} CSP</button></div>${low}`
}
async function campAttack(){const men=mapMenu.men.join(',');closeMapMenu();const r=await doAct('camp_attack',{soldiers:men});if(r?.report)raidSheet(r.report)}
function crewSquad(k){const max=S.rules[{wood:'woodcut',camp:'camp'}[mapMenu.step]||'mine'].crew,l=roadSoldiers().filter(s=>+s.squad===k).map(s=>+s.id),all=l.every(id=>mapMenu.men.includes(id));menuStep(mapMenu.step,{men:all?mapMenu.men.filter(id=>!l.includes(id)):[...new Set([...mapMenu.men,...l])].slice(0,max)})}
function pickTripSquad(n){readyHorses().length&&!shut('stable')&&horseRoom(squadMen(n))?menuStep('horses',{squad:n,horses:[]}):(mapMenu.squad=n,goTrip())}
function goTrip(){mapMenu.ally=0;mapMenu.route.kind==='long'&&allies().length?menuStep('ally'):startTrip()}
async function startTrip(){const m=mapMenu;closeMapMenu();if(await doAct('journey_start',{squad:m.squad,horses:m.horses.join(','),q:m.q,r:m.r,route:m.route.kind,ally:m.ally||0}))go('forest')}
/** Jobb oldali lap: a kiválasztott hexa leírása; admin nézetben a szerkesztője is. */
function mapPanel(){
 const box=$('#mapAction');if(!box)return;const h=mapSelected;if(!h){box.innerHTML='<h3>Felderítés</h3><p class="sub">Kattints egy hexára, és válaszd ki, mit csináljatok ott. A kérdőjeles hexákat egy szakasz felderítheti: új erdők, hegyek, helyőrségek és városok várnak. Minden város egy valódi római hely, a mai földrajzi helyén.</p>';return}
 const i=hexInfo(h),x=mapCells.get(`${h.q},${h.r}`)||{};
 box.innerHTML=`${i.prov?`<p class="eyebrow">${i.prov}</p>`:''}<h3>${i.title}</h3>${i.c&&SITE_ART[siteOf(i.c)]?`<img class="site-art" src="${asset(SITE_ART[siteOf(i.c)])}" alt="">`:''}<p class="sub">${i.text}</p>`+(S.mapAdmin&&!i.home&&inGrid(h.q,h.r)&&!isSea(h.q,h.r)?`<div class="work"><h4>Hexa szerkesztése · ${h.q}-${h.r}</h4><label class="field">Terep<select id="mapTerrain">${Object.entries(TERRAIN).map(([k,[n]])=>`<option value="${k}" ${x.terrain===k?'selected':''}>${n}</option>`).join('')}</select></label><label class="field">Helyőrség neve<input id="mapNpcName" maxlength="60" value="${esc(x.npc_name)}"></label><label class="field">Parancsnok neve<input id="mapCommanderName" maxlength="80" value="${esc(x.commander_name||'Ismeretlen parancsnok')}"></label><label class="field">Katonák száma<input id="mapTroopCount" type="number" min="0" max="100000" value="${+(x.troop_count??12)}"></label><button onclick="doAct('map_edit',{q:${h.q},r:${h.r},terrain:$('#mapTerrain').value,npc_name:$('#mapNpcName').value,commander_name:$('#mapCommanderName').value,troop_count:$('#mapTroopCount').value})">Hexa mentése</button><p class="sub">${+x.discovered===1?'A játékos már felfedezte.':'A játékos még nem fedezte fel.'}</p></div>`:'')
}

// [OLDALVÁLTÁS] Az aktuális oldal a címsorban is szerepel (#...), így a böngésző Vissza gombja is működik.
const PAGES={camp,officers,letters,research,quests,smithy,defence,command,barracks,store,stable,training,hospital,buildings,forest,map2,diplomacy,campaign,news,developer};
const NAV_PARENT={letters:'camp',research:'camp',smithy:'camp',defence:'camp',command:'camp',barracks:'camp',store:'camp',stable:'camp',training:'camp',hospital:'camp',buildings:'camp',forest:'map2'};
/** Kirajzolás; a data-keep jelölésű választók megtartják az értéküket. */
function view(title,html){const keep=[...document.querySelectorAll('#view [data-keep]')].map(e=>[e.id,e.value]);const focus=document.activeElement?.closest?.('#view button[id]')?.id;$('#title').textContent=title;$('#view').innerHTML=html;if(focus)document.getElementById(focus)?.focus({preventScroll:true});keep.forEach(([id,v])=>{const e=document.getElementById(id);if(e&&[...e.options].some(o=>o.value===v))e.value=v})}
function render(){if(!S)return;document.querySelectorAll('nav button').forEach(b=>{const k=PAGE_LOCK[b.dataset.page];if(!k)return;if(!b.querySelector('.nav-lock'))b.insertAdjacentHTML('beforeend',`<em class="nav-lock">${padlock}</em>`);b.classList.toggle('locked',shut(k));shut(k)?b.dataset.lock=k:delete b.dataset.lock});if(page==='developer'&&!S.mapAdmin)page='camp';document.querySelectorAll('nav button').forEach(b=>{const on=b.dataset.page===(NAV_PARENT[page]||page);b.classList.toggle('active',on);on?b.setAttribute('aria-current','page'):b.removeAttribute('aria-current')});shut(PAGE_LOCK[page])&&page!=='diplomacy'?lockPage(PAGE_LOCK[page]):PAGES[page]()}
function go(p){if(shut(PAGE_LOCK[p])&&!(p==='diplomacy'&&diploTab==='news'))return lockInfo(PAGE_LOCK[p]);if(page!==p){mapMenu=null;page=p;history.pushState(null,'','#'+p);scrollTo(0,0)}render()}
function fromHash(){const p=location.hash.slice(1);page=Object.hasOwn(PAGES,p)?p:'camp'}
addEventListener('popstate',()=>{mapMenu=null;fromHash();closeModal();render()});
document.querySelectorAll('nav button[data-page]').forEach(b=>b.addEventListener('click',()=>b.dataset.lock?lockInfo(b.dataset.lock):go(b.dataset.page)));
$('#modal').addEventListener('pointerdown',e=>{if(e.target.id==='modal')closeModal()});
addEventListener('keydown',e=>{if(e.key==='Escape'){$('#modal').hidden?closeMapMenu():closeModal()}});
addEventListener('resize',()=>drawMap());
$('#adminMode')?.addEventListener('change',async e=>{const i=e.target;i.disabled=true;try{await api('set_admin_mode',{enabled:i.checked?'1':'0'});location.reload()}catch(x){i.checked=!i.checked;i.disabled=false;toast(x.message,true)}});

// [AUTOMATIKUS FRISSÍTÉS] A visszaszámlálók maguktól járnak; ha valami lejár, vagy eltelik két perc, az állapot frissül.
let lastRefresh=Date.now();
const idle=()=>!busyRequest&&$('#modal').hidden&&!document.hidden&&!['INPUT','SELECT','TEXTAREA'].includes(document.activeElement?.tagName);
async function quietRefresh(){lastRefresh=Date.now();try{await refresh()}catch(e){/* a következő próbálkozás újra megkísérli */}}
setInterval(()=>{if(!S)return;let due=false;document.querySelectorAll('.timer').forEach(t=>{t.textContent=leftText(t.dataset.until);if(stamp(t.dataset.until)<=simNow())due=true});if(idle()&&Date.now()-lastRefresh>(due?15000:120000))quietRefresh()},10000);
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&S&&idle()&&Date.now()-lastRefresh>30000)quietRefresh()});

fromHash();
refresh().catch(e=>{$('#view').innerHTML=`<div class="notice"><p class="bad">A játékadatok nem töltődtek be: ${esc(e.message)}</p><button onclick="location.reload()">Újrapróbálás</button></div>`});
</script></body></html>
