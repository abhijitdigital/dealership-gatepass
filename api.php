<?php
// ============================================================
// api.php  — Maurya Mobility Backend API
// All AJAX/fetch calls from index.php hit this file
// ============================================================
require_once __DIR__.'/config.php';
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json;charset=utf-8');
header('X-Content-Type-Options: nosniff');
$action = trim($_REQUEST['action']??'');

// ── PERIOD HELPERS ───────────────────────────────────────────
// Returns the current calendar month as 'YYYY-MM' (IST)
function current_month(): string {
    return date('Y-m'); // config.php already sets Asia/Kolkata timezone
}
// Parse ?month= param: 'all' or blank → no filter; 'YYYY-MM' → exact month filter
function period_filter(string $col = 'period_month'): array {
    $m = trim($_GET['month'] ?? $_REQUEST['month'] ?? '');
    if (!$m || $m === 'all') return ['sql' => '', 'params' => []];
    if (!preg_match('/^\d{4}-\d{2}$/', $m)) return ['sql' => '', 'params' => []];
    return ['sql' => " AND $col = ?", 'params' => [$m]];
}

// ── LOGIN ───────────────────────────────────────────────────
if($action==='login'){
    $u = trim($_POST['username']??'');
    $p = trim($_POST['password']??'');
    if(!$u||!$p) jerr('Username and password required.');
    $hash = hash('sha256',$p);
    $stmt = db()->prepare('SELECT * FROM users WHERE username=? AND active=1 LIMIT 1');
    $stmt->execute([$u]);
    $user = $stmt->fetch();
    if(!$user) jerr('Invalid username or account inactive.');
    if($user['password_hash']&&$user['password_hash']!==$hash) jerr('Incorrect password.');
    session_regenerate_id(true);
    $_SESSION['uid']    = $user['id'];
    $_SESSION['username']=$user['username'];
    $_SESSION['name']   = $user['name'];
    $_SESSION['role']   = $user['role'];
    $_SESSION['branch'] = $user['branch'];
    $_SESSION['exp']    = time()+SESSION_TTL;
    add_audit('Login','User logged in: '.$u);
    unset($user['password_hash']);
    jout(['ok'=>true,'user'=>$user]);
}

if($action==='logout'){
    add_audit('Logout','');
    session_destroy();
    jout(['ok'=>true]);
}

if($action==='me'){
    require_auth();
    jout(['uid'=>$_SESSION['uid'],'username'=>$_SESSION['username'],'name'=>$_SESSION['name'],'role'=>$_SESSION['role'],'branch'=>$_SESSION['branch']]);
}

// ── USERS ────────────────────────────────────────────────────
if($action==='get_users'){
    require_auth();
    $rows = db()->query('SELECT id,username,name,role,branch,active,created_at,COALESCE(phone,\'\') AS phone FROM users ORDER BY id')->fetchAll();
    $rows = array_map(function($r){ $r['active']=(bool)$r['active']; return $r; }, $rows);
    jout($rows);
}

if($action==='create_user'){
    require_role(['admin']);
    $name   = trim($_POST['name']??'');
    $uname  = trim($_POST['username']??'');
    $pass   = $_POST['password']??'';
    $role   = $_POST['role']??'';
    $branch = $_POST['branch']??'all';
    if(!$name||!$uname||!$pass) jerr('All fields required.');
    if(strlen($pass)<4) jerr('Password must be at least 4 characters.');
    $st=db()->prepare('SELECT id FROM users WHERE username=?');$st->execute([$uname]);
    if($st->fetch()) jerr('Username already exists.');
    $hash=hash('sha256',$pass);
    $phone=trim($_POST['phone']??'');
    db()->prepare('INSERT INTO users(username,password_hash,name,role,branch,active,created_at,phone) VALUES(?,?,?,?,?,1,?,?)')
       ->execute([$uname,$hash,$name,$role,$branch,time()*1000,$phone]);
    add_audit('User Created','Username: '.$uname.' | Role: '.$role.' | Branch: '.$branch);
    jout(['ok'=>true]);
}

if($action==='reset_password'){
    require_role(['admin']);
    $uname = $_POST['username']??'';
    $pass  = $_POST['password']??'';
    if(!$pass||strlen($pass)<4) jerr('Password must be at least 4 characters.');
    db()->prepare('UPDATE users SET password_hash=? WHERE username=?')->execute([hash('sha256',$pass),$uname]);
    add_audit('Password Reset','Username: '.$uname);
    jout(['ok'=>true]);
}

if($action==='toggle_user'){
    require_role(['admin']);
    $uname = $_POST['username']??'';
    $st=db()->prepare('SELECT active FROM users WHERE username=?');$st->execute([$uname]);
    $u=$st->fetch();if(!$u) jerr('User not found.');
    $new=($u['active']?0:1);
    db()->prepare('UPDATE users SET active=? WHERE username=?')->execute([$new,$uname]);
    add_audit($new?'User Activated':'User Deactivated','Username: '.$uname);
    jout(['ok'=>true,'active'=>$new]);
}

if($action==='delete_user'){
    require_role(['admin']);
    $uname = trim($_POST['username']??'');
    if(!$uname) jerr('Username required.');
    if($uname==='admin') jerr('Cannot delete the admin account.');
    $st=db()->prepare('SELECT name FROM users WHERE username=?');$st->execute([$uname]);
    $u=$st->fetch();if(!$u) jerr('User not found.');
    db()->prepare('DELETE FROM users WHERE username=?')->execute([$uname]);
    add_audit('User Deleted','Username: '.$uname.' | Name: '.$u['name']);
    jout(['ok'=>true]);
}

// ── PRICE LIST ──────────────────────────────────────────────
if($action==='get_price_list'){
    require_auth();
    $rows=db()->query('SELECT * FROM price_list WHERE active=1 ORDER BY sn')->fetchAll();
    // Map to JS format: discEx, ins, onRoad2, etc.
    $out=array_map(fn($r)=>[
        'sn'=>(int)$r['sn'],'sku'=>$r['sku'],'model'=>$r['model'],'cc'=>(int)$r['cc'],
        'exShm'=>(int)$r['ex_shm'],'disc'=>(int)$r['disc'],'discEx'=>(int)$r['disc_ex'],
        'onRoad1'=>(int)$r['on_road1'],'onRoad2'=>(int)$r['on_road2'],'ins'=>(int)$r['ins'],
        'regProfit'=>(int)$r['reg_profit'],'dealerMargin'=>(int)$r['dealer_margin']
    ],$rows);
    jout($out);
}

if($action==='get_price_date'){
    require_auth();
    $st=db()->prepare('SELECT sval FROM settings WHERE skey=?');$st->execute(['price_effective_date']);
    $r=$st->fetch();jout(['date'=>$r?$r['sval']:'05.03.2026']);
}


if($action==='replace_price_list'){
    require_role(['admin']);
    $d=json_decode(file_get_contents('php://input'),true);
    $rows=$d['rows']??[];
    $date=trim($d['date']??'');
    if(!is_array($rows)||!count($rows)) jerr('No rows provided.');

    try{
        db()->beginTransaction();

        // Remove ALL existing price list rows
        db()->exec('DELETE FROM price_list');

        // Insert the complete new price list
        $stmt=db()->prepare(
            'INSERT INTO price_list(sn,sku,model,cc,ex_shm,disc,disc_ex,on_road1,on_road2,ins,dealer_margin,reg_profit,active)
             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,1)'
        );
        foreach($rows as $r){
            $sku=trim($r['sku']??'');
            if(!$sku) continue;
            $exShm  =(int)($r['exShm']??0);
            $disc   =(int)($r['disc']??0);
            $discEx =(int)($r['discEx']??max(0,$exShm-$disc));
            $stmt->execute([
                (int)($r['sn']??0),
                $sku,
                trim($r['model']??''),
                (int)($r['cc']??125),
                $exShm,
                $disc,
                $discEx,
                (int)($r['onRoad1']??0),
                (int)($r['onRoad2']??0),
                (int)($r['ins']??0),
                (int)($r['dealerMargin']??0),
                (int)($r['regProfit']??0),
            ]);
        }

        // Update effective date
        if($date){
            db()->prepare('INSERT INTO settings(skey,sval) VALUES(?,?) ON DUPLICATE KEY UPDATE sval=?')
               ->execute(['price_effective_date',$date,$date]);
        }

        db()->commit();
        add_audit('Price List Replaced',count($rows).' models | Effective: '.$date);
        jout(['ok'=>true,'replaced'=>count($rows)]);

    }catch(\PDOException $ex){
        if(db()->inTransaction()) db()->rollBack();
        jerr('Database error: '.$ex->getMessage());
    }
}

if($action==='save_price_date'){
    require_role(['admin']);
    $d=trim($_POST['date']??'');
    db()->prepare('INSERT INTO settings(skey,sval) VALUES(?,?) ON DUPLICATE KEY UPDATE sval=?')
       ->execute(['price_effective_date',$d,$d]);
    jout(['ok'=>true]);
}

// ── STOCK ────────────────────────────────────────────────────
if($action==='get_stock'){
    require_auth();
    $rows=db()->query('SELECT * FROM stock ORDER BY created_at DESC')->fetchAll();
    // Convert to JS camelCase format matching original
    $out=array_map(fn($r)=>[
        'id'=>$r['id'],'sku'=>$r['sku'],'model'=>$r['model'],'cc'=>(int)$r['cc'],
        'chassis'=>$r['chassis'],'engineNo'=>$r['engine_no']??'','colour'=>$r['colour'],'branch'=>$r['branch'],
        'status'=>$r['status'],'purchaseCost'=>(int)$r['purchase_cost'],
        'arrivedDate'=>$r['arrived_date'],'bookedBy'=>$r['booked_by'],
        'bookedForASD'=>$r['booked_for_asd'],'bookedAt'=>$r['booked_at'],
        'soldDate'=>$r['sold_date'],'soldTo'=>$r['sold_to'],'enteredBy'=>$r['entered_by']
    ],$rows);
    jout($out);
}

if($action==='save_stock_batch'){
    // Import from order sheet — receives array of stock objects
    require_role(['admin','order_manager','branch_manager','cam']);
    $items = json_decode(file_get_contents('php://input'),true);
    if(!is_array($items)) jerr('Invalid data.');
    $added=0;$dupes=0;
    $stmt=db()->prepare('INSERT IGNORE INTO stock(id,sku,model,cc,chassis,engine_no,colour,branch,status,purchase_cost,arrived_date,entered_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
    // Load price list from DB for server-side model resolution
    $plMap=[];
    $plRows=db()->query('SELECT sku,model,cc,disc_ex FROM price_list WHERE active=1')->fetchAll();
    foreach($plRows as $pl) $plMap[$pl['sku']]=$pl;

    foreach($items as $s){
        $chassis=trim($s['chassis']??'');
        if(!$chassis){$dupes++;continue;}
        $id=$s['id']??('STK'.uniqid());
        $sku=trim($s['sku']??'');
        // Server-side model resolution: always use price list when SKU exists
        $model=$s['model']??'';
        $cc=(int)($s['cc']??0);
        $purchaseCost=(int)($s['purchaseCost']??0);
        if($sku && isset($plMap[$sku])){
            $pl=$plMap[$sku];
            $model=$pl['model'];         // authoritative
            $cc=(int)$pl['cc'];          // authoritative
            if(!$purchaseCost) $purchaseCost=(int)round($pl['disc_ex']*0.92);
        }
        if(!$model) $model='Unknown';
        try{
            $stmt->execute([$id,$sku,$model,$cc,$chassis,trim($s['engineNo']??''),$s['colour']??'',$s['branch']??'','available',$purchaseCost,$s['arrivedDate']??'',$_SESSION['username']??'']);
            $added++;
        }catch(\PDOException $e){$dupes++;}
    }
    add_audit('Stock Imported',$added.' added, '.$dupes.' skipped');
    jout(['ok'=>true,'added'=>$added,'dupes'=>$dupes]);
}

if($action==='add_stock'){
    require_role(['admin','order_manager','branch_manager','cam']);
    $s=json_decode(file_get_contents('php://input'),true);
    if(!$s) { $s=$_POST; }
    $chassis=trim($s['chassis']??'');
    if(!$chassis) jerr('Chassis required.');
    $id=$s['id']??'STK'.uniqid();
    $sku=trim($s['sku']??'');
    $model=trim($s['model']??'');
    $cc=(int)($s['cc']??0);
    $purchaseCost=(int)($s['purchaseCost']??0);
    // Server-side price list lookup
    if($sku){
        $plRow=db()->prepare('SELECT model,cc,disc_ex FROM price_list WHERE sku=? AND active=1 LIMIT 1');
        $plRow->execute([$sku]);$pl=$plRow->fetch();
        if($pl){$model=$pl['model'];$cc=(int)$pl['cc'];if(!$purchaseCost)$purchaseCost=(int)round($pl['disc_ex']*0.92);}
    }
    if(!$model)$model='Unknown';
    try{
        db()->prepare('INSERT INTO stock(id,sku,model,cc,chassis,engine_no,colour,branch,status,purchase_cost,arrived_date,entered_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$id,$sku,$model,$cc,$chassis,trim($s['engineNo']??''),$s['colour']??'',$s['branch']??'','available',$purchaseCost,$s['arrivedDate']??'',$_SESSION['username']??'']);
        add_audit('Stock Added','Chassis: '.$chassis.' | Model: '.$model);
        jout(['ok'=>true,'id'=>$id]);
    }catch(\PDOException $e){ jerr('Chassis already exists.'); }
}

if($action==='update_stock'){
    require_role(['admin','order_manager','branch_manager','cam','gm_sales','director']);
    $id=trim($_POST['id']??'');
    $field=trim($_POST['field']??'');
    $val=trim($_POST['value']??'');
    $allowed=['status','booked_by','booked_for_asd','booked_at','branch','sold_date','sold_to','colour','engine_no'];
    if(!$id||!in_array($field,$allowed)) jerr('Invalid.');
    db()->prepare("UPDATE stock SET $field=? WHERE id=?")->execute([$val,$id]);
    add_audit('Stock Updated',"ID=$id $field=$val");
    jout(['ok'=>true]);
}

if($action==='delete_stock'){
    require_role(['admin','order_manager']);
    $id=trim($_POST['id']??'');
    db()->prepare('DELETE FROM stock WHERE id=?')->execute([$id]);
    add_audit('Stock Deleted',"ID=$id");
    jout(['ok'=>true]);
}

// ── SALES ────────────────────────────────────────────────────
if($action==='get_sales'){
    require_auth();
    $pf = period_filter();
    $sql = "SELECT * FROM sales WHERE 1=1".$pf['sql']." ORDER BY date DESC, created_at DESC";
    $st = db()->prepare($sql); $st->execute($pf['params']); $rows = $st->fetchAll();
    $out=array_map(fn($r)=>[
        'id'=>$r['id'],'date'=>$r['date'],'branch'=>$r['branch'],'salesperson'=>$r['salesperson'],
        'custName'=>$r['cust_name'],'custPhone'=>$r['cust_phone'],
        'sku'=>$r['sku'],'model'=>$r['model'],'cc'=>(int)$r['cc'],'chassis'=>$r['chassis'],
        'exShowroom'=>(int)$r['ex_showroom'],'insuranceCollected'=>(int)$r['insurance_collected'],
        'insuranceCo'=>$r['insurance_co'],'registration'=>(int)$r['registration'],
        'other'=>(int)$r['other'],'total'=>(int)$r['total'],
        'financed'=>(bool)$r['financed'],'loanAmount'=>(int)$r['loan_amount'],
        'financier'=>$r['financier'],'ddsa'=>(bool)$r['ddsa'],
        'accessoriesValue'=>(int)$r['accessories_value'],'purchaseCost'=>(int)$r['purchase_cost'],
        'enteredBy'=>$r['entered_by']
    ],$rows);
    jout($out);
}

if($action==='save_sale'){
    require_role(['admin','branch_manager','gm_sales','director']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d) $d=$_POST;
    $id=$d['id']??'S'.time().rand(100,999);
    $chassis=trim($d['chassis']??'');
    if(!$chassis) jerr('Chassis required.');
    $saleDate=trim($d['date']??date('Y-m-d'));
    $salePeriod=(preg_match('/^(\d{4}-\d{2})-\d{2}$/',$saleDate,$_m))?$_m[1]:current_month();
    try{
        db()->beginTransaction();
        db()->prepare('INSERT INTO sales(id,date,branch,salesperson,cust_name,cust_phone,sku,model,cc,chassis,ex_showroom,insurance_collected,insurance_co,registration,other,total,financed,loan_amount,financier,ddsa,accessories_value,purchase_cost,entered_by,period_month) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$id,$saleDate,$d['branch']??'',$d['salesperson']??'',$d['custName']??'',$d['custPhone']??'',$d['sku']??'',$d['model']??'',(int)($d['cc']??0),$chassis,(int)($d['exShowroom']??0),(int)($d['insuranceCollected']??0),$d['insuranceCo']??'',(int)($d['registration']??0),(int)($d['other']??0),(int)($d['total']??0),(int)($d['financed']??0),(int)($d['loanAmount']??0),$d['financier']??'',(int)($d['ddsa']??0),(int)($d['accessoriesValue']??0),(int)($d['purchaseCost']??0),$_SESSION['username']??'',$salePeriod]);
        db()->prepare("UPDATE stock SET status='sold',sold_date=?,sold_to=? WHERE chassis=? AND status!='sold'")
           ->execute([date('Y-m-d'),$d['custName']??$d['salesperson']??'',$chassis]);
        db()->commit();
        add_audit('Sale Entered','ID: '.$id.' Chassis: '.$chassis);
        jout(['ok'=>true,'id'=>$id]);
    }catch(\PDOException $e){
        if(db()->inTransaction()) db()->rollBack();
        jerr('Sale failed: '.$e->getMessage());
    }
}

if($action==='delete_sale'){
    require_role(['admin']);
    $id=trim($_POST['id']??'');
    // Get chassis to restore stock
    $st=db()->prepare('SELECT chassis FROM sales WHERE id=?');$st->execute([$id]);
    $sale=$st->fetch();
    if($sale){
        db()->prepare("UPDATE stock SET status='available',sold_date='',sold_to='' WHERE chassis=? AND status='sold'")->execute([$sale['chassis']]);
    }
    db()->prepare('DELETE FROM sales WHERE id=?')->execute([$id]);
    add_audit('Sale Deleted',"ID=$id");
    jout(['ok'=>true]);
}

// ── ENQUIRIES ────────────────────────────────────────────────
if($action==='get_enquiries'){
    require_auth();
    $pf = period_filter();
    $sql = "SELECT * FROM enquiries WHERE 1=1".$pf['sql']." ORDER BY created_at DESC";
    $st = db()->prepare($sql); $st->execute($pf['params']); $rows = $st->fetchAll();
    $out=array_map(fn($r)=>[
        'id'=>$r['id'],'date'=>$r['date'],'name'=>$r['name'],'mobile'=>$r['mobile'],
        'source'=>$r['source'],'sku'=>$r['sku'],'status'=>$r['status'],
        'remarks'=>$r['remarks'],'branch'=>$r['branch'],'enteredBy'=>$r['entered_by']
    ],$rows);
    jout($out);
}

if($action==='save_enquiry'){
    require_role(['admin','branch_manager','salesperson']);
    $d=json_decode(file_get_contents('php://input'),true)??$_POST;
    $id=$d['id']??('EQ'.time().rand(10,99));
    try{
    $enqDate=trim($d['date']??date('Y-m-d'));
    $enqPeriod=(preg_match('/^(\d{4}-\d{2})-\d{2}$/',$enqDate,$_m))?$_m[1]:current_month();
    db()->prepare('INSERT INTO enquiries(id,date,name,mobile,source,sku,status,remarks,branch,entered_by,period_month) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$id,$enqDate,$d['name']??'',$d['mobile']??'',$d['source']??'Walk-in',$d['sku']??'',$d['status']??'Hot',$d['remarks']??'',$d['branch']??'',$_SESSION['username']??'',$enqPeriod]);
    }catch(\PDOException $e){ jerr('Save failed: '.$e->getMessage()); }
    add_audit('Enquiry Saved','Customer: '.($d['name']??''));
    jout(['ok'=>true]);
}

// ── MESSAGES ────────────────────────────────────────────────
if($action==='get_messages'){
    require_auth();
    $pf = period_filter();
    $sql = "SELECT * FROM messages WHERE 1=1".$pf['sql']." ORDER BY created_at DESC";
    $st = db()->prepare($sql); $st->execute($pf['params']); $rows = $st->fetchAll();
    $out=array_map(fn($r)=>['id'=>$r['id'],'from'=>$r['from_name'],'to'=>$r['to_target'],'subject'=>$r['subject'],'body'=>$r['body'],'date'=>$r['msg_date']],$rows);
    jout($out);
}

if($action==='send_message'){
    require_role(['admin','director','gm_sales','branch_manager','cam']);
    $d=json_decode(file_get_contents('php://input'),true)??$_POST;
    if(!($d['subject']??'')||!($d['body']??'')) jerr('Subject and body required.');
    $id='MSG'.time().rand(10,99);
    $date=date('d/m/Y');
    db()->prepare('INSERT INTO messages(id,from_name,from_user,to_target,subject,body,msg_date,period_month) VALUES(?,?,?,?,?,?,?,?)')
       ->execute([$id,$_SESSION['name']??'',$_SESSION['username']??'',$d['to']??'all',$d['subject'],$d['body'],$date,current_month()]);
    add_audit('Message Sent','To: '.($d['to']??'all').' Subj: '.$d['subject']);
    jout(['ok'=>true]);
}

// ── APPROVED TARGETS ────────────────────────────────────────
if($action==='get_approved_targets'){
    require_auth();
    $rows=db()->query('SELECT target_key,value FROM approved_targets')->fetchAll();
    $map=[];foreach($rows as $r) $map[$r['target_key']]=(int)$r['value'];
    $branches=['Anishabad','Bhattacharya Road','Patna City','Zero Mile'];
    // Default targets if DB is empty
    $defaults=['retail'=>['T1'=>['Anishabad'=>150,'Bhattacharya Road'=>75,'Patna City'=>65,'Zero Mile'=>75],'T2'=>['Anishabad'=>160,'Bhattacharya Road'=>83,'Patna City'=>75,'Zero Mile'=>82],'T3'=>['Anishabad'=>170,'Bhattacharya Road'=>88,'Patna City'=>85,'Zero Mile'=>88]],'asd'=>['T1'=>150,'T2'=>180,'T3'=>225],'totalRetail'=>['T1'=>365,'T2'=>400,'T3'=>431],'grand'=>['T1'=>515,'T2'=>580,'T3'=>656]];
    $out=['retail'=>['T1'=>[],'T2'=>[],'T3'=>[]],'asd'=>[],'totalRetail'=>[],'grand'=>[]];
    foreach($branches as $b){
        foreach(['T1','T2','T3'] as $t){
            $out['retail'][$t][$b]=$map['retail_'.$t.'_'.$b]??$defaults['retail'][$t][$b]??0;
        }
    }
    foreach(['T1','T2','T3'] as $t){
        $out['asd'][$t]=$map['asd_'.$t]??$defaults['asd'][$t]??0;
        $out['totalRetail'][$t]=$map['totalRetail_'.$t]??$defaults['totalRetail'][$t]??0;
        $out['grand'][$t]=$map['grand_'.$t]??$defaults['grand'][$t]??0;
    }
    jout($out);
}

if($action==='save_approved_targets'){
    require_role(['admin','director']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!is_array($d)) jerr('Invalid.');
    $stmt=db()->prepare('INSERT INTO approved_targets(target_key,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=?');
    // retail per branch
    foreach(['Anishabad','Bhattacharya Road','Patna City','Zero Mile'] as $b){
        foreach(['T1','T2','T3'] as $t){
            $v=(int)($d['retail'][$t][$b]??0);
            $stmt->execute(['retail_'.$t.'_'.$b,$v,$v]);
        }
    }
    foreach(['asd','totalRetail','grand'] as $type){
        foreach(['T1','T2','T3'] as $t){
            $v=(int)($d[$type][$t]??0);
            $stmt->execute([$type.'_'.$t,$v,$v]);
        }
    }
    add_audit('Approved Targets Saved','');
    jout(['ok'=>true]);
}

// ── TARGET REQUESTS ─────────────────────────────────────────
if($action==='get_target_requests'){
    require_auth();
    $pf = period_filter();
    $sql = "SELECT * FROM target_requests WHERE 1=1".$pf['sql']." ORDER BY created_at DESC";
    $st = db()->prepare($sql); $st->execute($pf['params']); $rows = $st->fetchAll();
    $out=array_map(fn($r)=>[
        'id'=>$r['id'],'type'=>$r['type'],
        'submittedBy'=>$r['submitted_by'],'submittedByName'=>$r['submitted_by_name'],
        'submittedByRole'=>$r['submitted_by_role'],'submittedAt'=>$r['submitted_at'],
        'branch'=>$r['branch'],'proposed'=>json_decode($r['proposed_json'],true),
        'status'=>$r['status'],'directorNote'=>$r['director_note'],
        'reviewedAt'=>$r['reviewed_at'],'reviewedBy'=>$r['reviewed_by']
    ],$rows);
    jout($out);
}

if($action==='save_target_request'){
    require_role(['admin','gm_sales','branch_manager','director']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d) jerr('Invalid.');
    $id=$d['id']??'TREQ'.time();
    $proposed=json_encode($d['proposed']??[]);
    $status=$d['status']??'pending';
    // UPSERT — update if request already exists (e.g. when status is updated)
    db()->prepare('INSERT INTO target_requests(id,type,submitted_by,submitted_by_name,submitted_by_role,submitted_at,branch,proposed_json,status,director_note,reviewed_at,reviewed_by,period_month)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE status=VALUES(status),director_note=VALUES(director_note),reviewed_at=VALUES(reviewed_at),reviewed_by=VALUES(reviewed_by),proposed_json=VALUES(proposed_json)')
       ->execute([$id,$d['type']??'branch_targets',$d['submittedBy']??'',$d['submittedByName']??'',$d['submittedByRole']??'',$d['submittedAt']??'',$d['branch']??'all',$proposed,$status,$d['directorNote']??'',$d['reviewedAt']??'',$d['reviewedBy']??'',current_month()]);
    jout(['ok'=>true,'id'=>$id]);
}

if($action==='update_target_request'){
    require_role(['admin','director','gm_sales']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d||!($d['id']??'')) jerr('Invalid.');
    db()->prepare('UPDATE target_requests SET status=?,director_note=?,reviewed_at=?,reviewed_by=? WHERE id=?')
       ->execute([$d['status']??'pending',$d['directorNote']??'',$d['reviewedAt']??'',$d['reviewedBy']??'',$d['id']]);
    add_audit('Target Request '.ucfirst($d['status']??''),'ID: '.$d['id']);
    jout(['ok'=>true]);
}

// ── SP TARGETS ──────────────────────────────────────────────
if($action==='get_sp_targets'){
    require_auth();
    $branch=trim($_GET['branch']??'');
    if($branch){
        $st=db()->prepare('SELECT branch,username,target FROM sp_targets WHERE branch=?');
        $st->execute([$branch]);
    } else {
        $st=db()->query('SELECT branch,username,target FROM sp_targets');
    }
    $rows=$st->fetchAll();
    $map=[];
    foreach($rows as $r){
        $t2=(int)($r['t2']??$r['target']??0);
        $map[$r['branch']][$r['username']]=[
            'T1'=>(int)($r['t1']??$r['target']??0),
            'T2'=>$t2,
            'T3'=>(int)($r['t3']??$r['target']??0),
            'target'=>$t2
        ];
    }
    jout($map);
}

if($action==='save_sp_targets'){
    require_role(['admin','branch_manager','gm_sales']);
    $d=json_decode(file_get_contents('php://input'),true);
    $branch=$d['branch']??'';
    $targets=$d['targets']??[];
    if(!$branch||!is_array($targets)) jerr('Invalid.');
    $stmt=db()->prepare('INSERT INTO sp_targets(branch,username,target,t1,t2,t3) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE target=VALUES(target),t1=VALUES(t1),t2=VALUES(t2),t3=VALUES(t3)');
    foreach($targets as $uname=>$tgt){
        if(is_array($tgt)){
            $t1=(int)($tgt['T1']??0); $t2=(int)($tgt['T2']??0); $t3=(int)($tgt['T3']??0);
        } else { $t1=$t2=$t3=(int)$tgt; }
        $stmt->execute([$branch,$uname,$t2,$t1,$t2,$t3]);
    }
    add_audit('SP Targets Saved','Branch: '.$branch);
    jout(['ok'=>true]);
}

// ── INCENTIVE STRUCTURE ─────────────────────────────────────
if($action==='get_incentive_structure'){
    require_auth();
    $st=db()->query('SELECT data_json FROM incentive_structure ORDER BY id DESC LIMIT 1');
    $r=$st->fetch();
    jout($r ? json_decode($r['data_json'],true) : null);
}

if($action==='save_incentive_structure'){
    require_role(['admin','director']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d) jerr('Invalid.');
    $json=json_encode($d);
    db()->prepare('UPDATE incentive_structure SET data_json=?,updated_by=? WHERE id=1')
       ->execute([$json,$_SESSION['name']??'']);
    add_audit('Incentive Structure Saved','By '.($_SESSION['name']??''));
    jout(['ok'=>true]);
}

// ── AUDIT LOG ───────────────────────────────────────────────
if($action==='get_audit'){
    require_role(['admin','director']);
    $limit=min((int)($_GET['limit']??200),500);
    $st=db()->prepare('SELECT * FROM audit_log ORDER BY created_at DESC LIMIT ?');
    $st->execute([$limit]);
    $rows=$st->fetchAll();
    jout($rows);
}

// ── REPORTS / STATS ─────────────────────────────────────────
if($action==='get_dashboard_stats'){
    require_auth();
    $pf = period_filter();
    $sql = "SELECT branch,COUNT(*) as units,SUM(insurance_collected) as total_ins,SUM(accessories_value) as total_acc,SUM(loan_amount) as total_loan,SUM(financed) as fin_count,SUM(ddsa) as ddsa_count FROM sales WHERE 1=1".$pf['sql']." GROUP BY branch";
    $st = db()->prepare($sql); $st->execute($pf['params']);
    jout($st->fetchAll());
}

// Client-side audit passthrough
if($action==='add_audit_client'){
    if(session_status()!==PHP_SESSION_ACTIVE)session_start();
    $a=trim($_POST['aaction']??'');
    $d=trim($_POST['detail']??'');
    if($a) add_audit($a,$d);
    jout(['ok'=>true]);
}

if($action==='get_import_logs'){
    require_role(['admin','order_manager','gm_sales','director']);
    $rows=db()->query('SELECT id,filename,imported_at,imported_by,vehicles_added,vehicles_skipped FROM import_logs ORDER BY imported_at DESC LIMIT 50')->fetchAll();
    $out=array_map(fn($r)=>['id'=>$r['id'],'filename'=>$r['filename'],'importedAt'=>$r['imported_at'],'importedBy'=>$r['imported_by'],'added'=>(int)$r['vehicles_added'],'skipped'=>(int)$r['vehicles_skipped']],$rows);
    jout($out);
}

if($action==='save_import_log'){
    require_role(['admin','order_manager','branch_manager','cam','gm_sales']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d) jerr('Invalid.');
    $id='IMP'.time().rand(10,99);
    $filename=trim($d['filename']??'unknown');
    $added=(int)($d['added']??0);
    $skipped=(int)($d['skipped']??0);
    $fileData=$d['fileData']??''; // base64 encoded file
    db()->prepare('INSERT INTO import_logs(id,filename,imported_at,imported_by,vehicles_added,vehicles_skipped,file_data) VALUES(?,?,?,?,?,?,?)')
       ->execute([$id,$filename,date('Y-m-d H:i:s'),$_SESSION['name']??'',$added,$skipped,$fileData]);
    add_audit('Stock File Imported',$filename.' | Added: '.$added.' | Skipped: '.$skipped);
    jout(['ok'=>true,'id'=>$id]);
}

if($action==='download_import_file'){
    require_role(['admin','order_manager','gm_sales','director']);
    $id=trim($_GET['id']??'');
    if(!$id) jerr('ID required.');
    $st=db()->prepare('SELECT filename,file_data FROM import_logs WHERE id=?');
    $st->execute([$id]);
    $row=$st->fetch();
    if(!$row||!$row['file_data']) jerr('File not found.');
    $binary=base64_decode($row['file_data']);
    $ext=strtolower(pathinfo($row['filename'],PATHINFO_EXTENSION));
    $mime=($ext==='csv'?'text/csv':($ext==='xlsx'?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'application/vnd.ms-excel'));
    header('Content-Type: '.$mime);
    header('Content-Disposition: attachment; filename="'.addslashes($row['filename']).'"');
    header('Content-Length: '.strlen($binary));
    echo $binary;
    exit;
}

if($action==='delete_import_file'){
    require_role(['admin']); // Admin only
    $id=trim($_POST['id']??'');
    if(!$id) jerr('ID required.');
    $st=db()->prepare('SELECT filename FROM import_logs WHERE id=?');
    $st->execute([$id]);
    $row=$st->fetch();
    if(!$row) jerr('File not found.');
    db()->prepare('DELETE FROM import_logs WHERE id=?')->execute([$id]);
    add_audit('Import File Deleted','File: '.$row['filename'].' | ID: '.$id);
    jout(['ok'=>true]);
}

if($action==='get_price_list_logs'){
    require_role(['admin']);
    $rows=db()->query('SELECT id,filename,uploaded_at,uploaded_by,models_updated FROM price_list_logs ORDER BY uploaded_at DESC LIMIT 50')->fetchAll();
    $out=array_map(fn($r)=>['id'=>$r['id'],'filename'=>$r['filename'],'uploadedAt'=>$r['uploaded_at'],'uploadedBy'=>$r['uploaded_by'],'modelsUpdated'=>(int)$r['models_updated']],$rows);
    jout($out);
}

if($action==='save_price_list_log'){
    require_role(['admin']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d) jerr('Invalid.');
    $id='PL'.time().rand(10,99);
    $fileData=$d['fileData']??'';
    db()->prepare('INSERT INTO price_list_logs(id,filename,uploaded_at,uploaded_by,models_updated,file_data) VALUES(?,?,?,?,?,?)')
       ->execute([$id,$d['filename']??'unknown',date('Y-m-d H:i:s'),$_SESSION['name']??'',(int)($d['modelsUpdated']??0),$fileData]);
    jout(['ok'=>true,'id'=>$id]);
}

if($action==='download_price_list_file'){
    require_role(['admin']);
    $id=trim($_GET['id']??'');
    if(!$id) jerr('ID required.');
    $st=db()->prepare('SELECT filename,file_data FROM price_list_logs WHERE id=?');
    $st->execute([$id]);
    $row=$st->fetch();
    if(!$row||!$row['file_data']) jerr('File not found.');
    $binary=base64_decode($row['file_data']);
    $ext=strtolower(pathinfo($row['filename'],PATHINFO_EXTENSION));
    $mime=($ext==='csv'?'text/csv':($ext==='xlsx'?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'application/vnd.ms-excel'));
    header('Content-Type: '.$mime);
    header('Content-Disposition: attachment; filename="'.addslashes($row['filename']).'"');
    header('Content-Length: '.strlen($binary));
    echo $binary;
    exit;
}

if($action==='delete_price_list_file'){
    require_role(['admin']);
    $id=trim($_POST['id']??'');
    if(!$id) jerr('ID required.');
    $st=db()->prepare('SELECT filename FROM price_list_logs WHERE id=?');
    $st->execute([$id]);
    $row=$st->fetch();
    if(!$row) jerr('File not found.');
    db()->prepare('DELETE FROM price_list_logs WHERE id=?')->execute([$id]);
    add_audit('Price List File Deleted','File: '.$row['filename']);
    jout(['ok'=>true]);
}

// ── SHARABLE MANUALS ──────────────────────────────────────────
// Reads the existing backend folder tree: manuals/<Model>/<Language>/<file>
define('MANUALS_DIR', __DIR__.'/manuals');

// Sanitize a single path segment (model / language / filename) — no traversal.
function manuals_safe_seg(string $s): string {
    $s = basename(trim($s));
    if ($s === '' || $s === '.' || $s === '..') jerr('Invalid path.');
    return $s;
}
// List only visible subfolders of a directory, sorted alphabetically.
function manuals_list_dirs(string $dir): array {
    if (!is_dir($dir)) return [];
    $items = array_values(array_filter(scandir($dir), fn($f) => $f[0] !== '.' && is_dir($dir.'/'.$f)));
    sort($items, SORT_NATURAL | SORT_FLAG_CASE);
    return $items;
}

if($action==='list_manual_models'){
    require_auth(); // any logged-in role, including salesperson
    jout(manuals_list_dirs(MANUALS_DIR));
}

if($action==='list_manual_languages'){
    require_auth();
    $model = manuals_safe_seg($_GET['model'] ?? '');
    jout(manuals_list_dirs(MANUALS_DIR.'/'.$model));
}

if($action==='list_manual_files'){
    require_auth();
    $model    = manuals_safe_seg($_GET['model'] ?? '');
    $language = manuals_safe_seg($_GET['language'] ?? '');
    $dir = MANUALS_DIR.'/'.$model.'/'.$language;
    if (!is_dir($dir)) jout([]);
    $files = array_values(array_filter(scandir($dir), fn($f) => $f[0] !== '.' && is_file($dir.'/'.$f)));
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);
    $out = array_map(function($f) use ($dir) {
        return ['name'=>$f, 'size'=>filesize($dir.'/'.$f), 'ext'=>strtolower(pathinfo($f, PATHINFO_EXTENSION))];
    }, $files);
    jout($out);
}

if($action==='view_manual_file'){
    require_auth(); // any logged-in role, including salesperson, can open a manual
    $model    = manuals_safe_seg($_GET['model'] ?? '');
    $language = manuals_safe_seg($_GET['language'] ?? '');
    $filename = manuals_safe_seg($_GET['file'] ?? '');
    $path = MANUALS_DIR.'/'.$model.'/'.$language.'/'.$filename;
    $real = realpath($path);
    $realRoot = realpath(MANUALS_DIR);
    if (!$real || !$realRoot || strpos($real, $realRoot.DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) jerr('File not found.');
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $mimes = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp'];
    header('Content-Type: '.($mimes[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: inline; filename="'.addslashes($filename).'"');
    header('Content-Length: '.filesize($real));
    readfile($real);
    exit;
}

if($action==='upload_manual_file'){
    require_role(['admin','gm_sales','director']);
    $model    = manuals_safe_seg($_POST['model'] ?? '');
    $language = manuals_safe_seg($_POST['language'] ?? '');
    if(!isset($_FILES['file'])||$_FILES['file']['error']!==UPLOAD_ERR_OK) jerr('Please choose a file to upload.');
    $orig = manuals_safe_seg($_FILES['file']['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if(!in_array($ext, ['pdf','jpg','jpeg','png','gif','webp'], true)) jerr('Only PDF or image files are allowed.');
    $dir = MANUALS_DIR.'/'.$model.'/'.$language;
    if(!is_dir($dir)) mkdir($dir, 0755, true);
    $dest = $dir.'/'.$orig;
    if(!move_uploaded_file($_FILES['file']['tmp_name'], $dest)) jerr('Failed to save file on server.');
    add_audit('Manual Uploaded', $model.' / '.$language.' / '.$orig);
    jout(['ok'=>true]);
}

if($action==='delete_manual_file'){
    require_role(['admin']);
    $model    = manuals_safe_seg($_POST['model'] ?? '');
    $language = manuals_safe_seg($_POST['language'] ?? '');
    $filename = manuals_safe_seg($_POST['file'] ?? '');
    $path = MANUALS_DIR.'/'.$model.'/'.$language.'/'.$filename;
    $real = realpath($path);
    $realRoot = realpath(MANUALS_DIR);
    if (!$real || !$realRoot || strpos($real, $realRoot.DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) jerr('File not found.');
    @unlink($real);
    add_audit('Manual Deleted', $model.' / '.$language.' / '.$filename);
    jout(['ok'=>true]);
}


if($action==='repair_stock_models'){
    require_role(['admin','order_manager','gm_sales']);
    $items=json_decode(file_get_contents('php://input'),true);
    if(!is_array($items)) jerr('Invalid data.');
    // Load price list for authoritative model names
    $pl=[];
    $rows=db()->query('SELECT sku,model,cc FROM price_list WHERE active=1')->fetchAll();
    foreach($rows as $r) $pl[$r['sku']]=$r;
    $fixed=0;
    $stmt=db()->prepare('UPDATE stock SET model=?,cc=? WHERE id=?');
    foreach($items as $item){
        $id=trim($item['id']??'');
        $sku=trim($item['sku']??'');
        if(!$id||!$sku||!isset($pl[$sku]))continue;
        $correctModel=$pl[$sku]['model'];
        $correctCc=(int)$pl[$sku]['cc'];
        $stmt->execute([$correctModel,$correctCc,$id]);
        $fixed++;
    }
    add_audit('Stock Models Repaired',$fixed.' records corrected from price list');
    jout(['ok'=>true,'fixed'=>$fixed]);
}


if($action==='cleanup_bm_requests'){
    require_role(['admin','director']);
    // Reject all pending target_requests submitted by branch_manager role
    // These should never appear in Director portal — they belong to GM portal
    $affected=db()->exec("UPDATE target_requests SET status='rejected', director_note='Auto-cleared: BM requests do not require Director approval' WHERE submitted_by_role='branch_manager' AND status='pending'");
    add_audit('BM Requests Cleared','Auto-rejected '.$affected.' BM target requests from Director view');
    jout(['ok'=>true,'cleared'=>$affected]);
}


if($action==='get_dsa_banks'){
    require_auth();
    $rows=db()->query('SELECT id,name,dsa_pct FROM dsa_banks ORDER BY name')->fetchAll();
    $out=array_map(fn($r)=>['id'=>$r['id'],'name'=>$r['name'],'dsaPct'=>(float)$r['dsa_pct']],$rows);
    jout($out);
}

if($action==='save_dsa_bank'){
    require_role(['admin']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d||!($d['name']??'')) jerr('Name required.');
    $id=$d['id']??'DSA'.time();
    $name=trim($d['name']);
    $dsaPct=(float)($d['dsaPct']??0);
    db()->prepare('INSERT INTO dsa_banks(id,name,dsa_pct) VALUES(?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),dsa_pct=VALUES(dsa_pct)')
       ->execute([$id,$name,$dsaPct]);
    add_audit('DSA Bank Saved','Bank: '.$name.' | DSA: '.$dsaPct.'%');
    jout(['ok'=>true,'id'=>$id]);
}

if($action==='delete_dsa_bank'){
    require_role(['admin']);
    $id=trim($_POST['id']??'');
    if(!$id) jerr('ID required.');
    $st=db()->prepare('SELECT name FROM dsa_banks WHERE id=?');$st->execute([$id]);
    $row=$st->fetch();if(!$row) jerr('Bank not found.');
    db()->prepare('DELETE FROM dsa_banks WHERE id=?')->execute([$id]);
    add_audit('DSA Bank Deleted','Bank: '.$row['name']);
    jout(['ok'=>true]);
}


if($action==='get_ins_companies'){
    require_auth();
    $rows=db()->query('SELECT id,name,ins_pct_125,ins_pct_126 FROM ins_companies ORDER BY name')->fetchAll();
    $out=array_map(fn($r)=>['id'=>$r['id'],'name'=>$r['name'],'ins125'=>(float)$r['ins_pct_125'],'ins126'=>(float)$r['ins_pct_126']],$rows);
    jout($out);
}

if($action==='save_ins_company'){
    require_role(['admin']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d||!($d['name']??'')) jerr('Name required.');
    $id=$d['id']??'INS'.time();
    $name=trim($d['name']);
    $ins125=(float)($d['ins125']??42);
    $ins126=(float)($d['ins126']??37.5);
    db()->prepare('INSERT INTO ins_companies(id,name,ins_pct_125,ins_pct_126) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),ins_pct_125=VALUES(ins_pct_125),ins_pct_126=VALUES(ins_pct_126)')
       ->execute([$id,$name,$ins125,$ins126]);
    add_audit('Insurance Company Saved','Co: '.$name.' | ≤125cc: '.$ins125.'% | ≥126cc: '.$ins126.'%');
    jout(['ok'=>true,'id'=>$id]);
}

if($action==='delete_ins_company'){
    require_role(['admin']);
    $id=trim($_POST['id']??'');
    if(!$id) jerr('ID required.');
    $st=db()->prepare('SELECT name FROM ins_companies WHERE id=?');$st->execute([$id]);
    $row=$st->fetch();if(!$row) jerr('Company not found.');
    db()->prepare('DELETE FROM ins_companies WHERE id=?')->execute([$id]);
    add_audit('Insurance Company Deleted','Co: '.$row['name']);
    jout(['ok'=>true]);
}


if($action==='get_asd_sales'){
    require_auth();
    $pf = period_filter();
    $sql = "SELECT * FROM asd_sales WHERE 1=1".$pf['sql']." ORDER BY date DESC, created_at DESC";
    $st = db()->prepare($sql); $st->execute($pf['params']); $rows = $st->fetchAll();
    $out=array_map(fn($r)=>['id'=>$r['id'],'date'=>$r['date'],'chassis'=>$r['chassis'],
        'sku'=>$r['sku'],'model'=>$r['model'],'cc'=>(int)$r['cc'],'colour'=>$r['colour'],
        'asdName'=>$r['asd_name'],'invoicePrice'=>(int)$r['invoice_price'],
        'branch'=>$r['branch'],'enteredBy'=>$r['entered_by'],'notes'=>$r['notes']??''
    ],$rows);
    jout($out);
}

if($action==='save_asd_sale'){
    require_role(['admin','cam','gm_sales','director']);
    $d=json_decode(file_get_contents('php://input'),true);
    if(!$d) jerr('Invalid data.');
    $chassis=trim($d['chassis']??'');
    if(!$chassis) jerr('Chassis number required.');
    $asdName=trim($d['asdName']??'');
    if(!$asdName) jerr('ASD name required.');
    $id=$d['id']??('ASD'.time().rand(10,99));
    $asdDate=trim($d['date']??date('Y-m-d'));
    $asdPeriod=(preg_match('/^(\d{4}-\d{2})-\d{2}$/',$asdDate,$_m))?$_m[1]:current_month();
    try{
        db()->prepare('INSERT INTO asd_sales(id,date,chassis,sku,model,cc,colour,asd_name,invoice_price,branch,entered_by,notes,period_month) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$id,$asdDate,$chassis,$d['sku']??'',$d['model']??'',(int)($d['cc']??0),$d['colour']??'',$asdName,(int)($d['invoicePrice']??0),$d['branch']??'',$_SESSION['username']??'',$d['notes']??'',$asdPeriod]);
        // Mark stock as sold to ASD
        db()->prepare("UPDATE stock SET status='sold',sold_date=?,sold_to=? WHERE chassis=? AND status!='sold'")
           ->execute([date('Y-m-d'),'ASD: '.$asdName,$chassis]);
        add_audit('ASD Sale Entered','Chassis: '.$chassis.' | ASD: '.$asdName.' | Price: '.(int)($d['invoicePrice']??0));
        jout(['ok'=>true,'id'=>$id]);
    }catch(\PDOException $e){ jerr('Chassis already in ASD sales or not found.'); }
}

if($action==='delete_asd_sale'){
    require_role(['admin']);
    $id=trim($_POST['id']??'');
    $st=db()->prepare('SELECT chassis FROM asd_sales WHERE id=?');$st->execute([$id]);
    $row=$st->fetch();
    if($row){
        // Restore stock to available
        db()->prepare("UPDATE stock SET status='available',sold_date='',sold_to='' WHERE chassis=? AND status='sold'")->execute([$row['chassis']]);
    }
    db()->prepare('DELETE FROM asd_sales WHERE id=?')->execute([$id]);
    add_audit('ASD Sale Deleted','ID: '.$id);
    jout(['ok'=>true]);
}


if($action==='update_user_phone'){
    require_role(['admin']);
    $d=json_decode(file_get_contents('php://input'),true);
    $uname=trim($d['username']??'');
    $phone=trim($d['phone']??'');
    if(!$uname) jerr('Username required.');
    db()->prepare('UPDATE users SET phone=? WHERE username=?')->execute([$phone,$uname]);
    add_audit('User Phone Updated','User: '.$uname.' Phone: '.$phone);
    jout(['ok'=>true]);
}

// ── AVAILABLE MONTHS (for history dropdowns) ─────────────────
// Returns distinct period_month values across transactional tables,
// sorted newest first. Used by the frontend to populate history pickers.
if($action==='get_available_months'){
    require_auth();
    $st = db()->query(
        "SELECT DISTINCT period_month FROM (
            SELECT period_month FROM sales     WHERE period_month != ''
            UNION ALL
            SELECT period_month FROM asd_sales WHERE period_month != ''
            UNION ALL
            SELECT period_month FROM enquiries  WHERE period_month != ''
        ) t
        WHERE period_month REGEXP '^[0-9]{4}-[0-9]{2}$'
          AND CAST(RIGHT(period_month, 2) AS UNSIGNED) BETWEEN 1 AND 12
          AND CAST(LEFT(period_month, 4)  AS UNSIGNED) BETWEEN 2020 AND 2099
        ORDER BY period_month DESC"
    );
    $rows = $st->fetchAll(PDO::FETCH_COLUMN);
    jout($rows ?: []);
}

// ── HISTORY SUMMARY (monthly roll-up for reports) ─────────────
// Returns per-month aggregates for sales and asd_sales.
// Optional ?from=YYYY-MM&to=YYYY-MM to bound the range.
if($action==='get_history_summary'){
    require_auth();
    $from = trim($_GET['from'] ?? '');
    $to   = trim($_GET['to']   ?? '');

    $whereS = "WHERE period_month != ''";
    $paramsS = [];
    if ($from) { $whereS .= " AND period_month >= ?"; $paramsS[] = $from; }
    if ($to)   { $whereS .= " AND period_month <= ?"; $paramsS[] = $to; }

    $stS = db()->prepare(
        "SELECT period_month,
                COUNT(*) AS units,
                SUM(total) AS total_value,
                SUM(financed) AS financed_count,
                SUM(loan_amount) AS total_loan,
                SUM(insurance_collected) AS total_ins,
                SUM(accessories_value) AS total_acc
         FROM sales $whereS
         GROUP BY period_month ORDER BY period_month DESC"
    );
    $stS->execute($paramsS);
    $salesSummary = $stS->fetchAll();

    $stA = db()->prepare(
        "SELECT period_month,
                COUNT(*) AS units,
                SUM(invoice_price) AS total_value
         FROM asd_sales $whereS
         GROUP BY period_month ORDER BY period_month DESC"
    );
    $stA->execute($paramsS);
    $asdSummary = $stA->fetchAll();

    jout(['sales' => $salesSummary, 'asd' => $asdSummary]);
}

// ── DELIVERY WORKFLOW HELPERS ───────────────────────────────
// NEW LOGIC: PDI now runs on a vehicle while it is still in STOCK
// (status='available'), against an "interested customer" (name +
// phone) — not after a sale is entered. The chassis is locked
// ('reserved') for the duration of PDI → Delivery Checklist →
// Gatepass. Everything below is keyed by `chassis`.
function send_otp_mail(string $to, string $name, string $otp): bool {
    if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $subject = 'Your Gatepass OTP — Maurya Mobility';
    $body    = "Dear $name,\r\n\r\nYour One-Time Password (OTP) for vehicle gatepass release is: $otp\r\n\r\nPlease share this OTP with our delivery team only after you are fully satisfied with the vehicle handover.\r\n\r\nThank you for choosing Maurya Mobility.";
    $headers = "From: Maurya Mobility <no-reply@" . ($_SERVER['HTTP_HOST'] ?? 'mauryamobility.com') . ">\r\n" .
               "Content-Type: text/plain; charset=utf-8\r\n";
    try { return @mail($to, $subject, $body, $headers); } catch (\Throwable $e) { return false; }
}

function schedule_followups(string $chassis, string $model, string $branch, string $custName, string $custPhone, string $custEmail): void {
    // Wipe any previous (re-delivery / re-generation) followups for this chassis first
    db()->prepare('DELETE FROM delivery_followups WHERE chassis=?')->execute([$chassis]);
    $stages = [
        ['stage'=>'H24', 'role'=>'telecaller', 'days'=>1],
        ['stage'=>'D15', 'role'=>'telecaller', 'days'=>15],
        ['stage'=>'D25', 'role'=>'cre',        'days'=>25],
    ];
    $ins = db()->prepare('INSERT INTO delivery_followups(chassis,model,branch,cust_name,cust_phone,cust_email,stage,assigned_role,due_date) VALUES(?,?,?,?,?,?,?,?,?)');
    foreach ($stages as $s) {
        $due = date('Y-m-d', strtotime('+' . $s['days'] . ' days'));
        $ins->execute([$chassis, $model, $branch, $custName, $custPhone, $custEmail, $s['stage'], $s['role'], $due]);
    }
}

// ── PDI PORTAL (technician — pre-sale, on stock chassis) ──
// Step 1: pick a Model → Chassis from AVAILABLE stock, enter the
// interested customer's name + phone, start PDI. This reserves the
// chassis so it can't be sold to anyone else mid-inspection.
if ($action === 'request_pdi') {
    require_role(['pdi','admin','branch_manager','salesperson']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $chassis     = trim($d['chassis'] ?? '');
    $custName    = trim($d['cust_name'] ?? '');
    $custPhone   = trim($d['cust_phone'] ?? '');
    $custEmail   = trim($d['cust_email'] ?? '');
    $salesperson = trim($d['salesperson'] ?? '');
    if (!$chassis) jerr('Please select a chassis.');
    if (!$custName) jerr('Interested customer name is required.');
    if (!$custPhone) jerr('Interested customer phone is required.');
    if (!$custEmail || !filter_var($custEmail, FILTER_VALIDATE_EMAIL)) jerr('A valid Email Address is required.');
    if (!$salesperson) jerr('Please select the salesperson this vehicle should go to.');

    // Validate the chosen salesperson is a real, active salesperson account
    $stU = db()->prepare("SELECT username, name FROM users WHERE username=? AND role='salesperson' AND active=1");
    $stU->execute([$salesperson]);
    $spUser = $stU->fetch();
    if (!$spUser) jerr('Selected salesperson is invalid or inactive.');

    $st = db()->prepare('SELECT * FROM stock WHERE chassis=?');
    $st->execute([$chassis]);
    $stk = $st->fetch();
    if (!$stk) jerr('Chassis not found in stock.');
    if ($stk['status'] === 'sold') jerr('This vehicle is already sold.');
    if ($stk['status'] === 'reserved') jerr('This vehicle is already reserved for PDI/delivery.');

    try {
        db()->beginTransaction();
        db()->prepare("UPDATE stock SET status='reserved', interested_cust_name=?, interested_cust_phone=?, interested_cust_email=?, assigned_salesperson=?, pdi_delivery_status='pending', delivered_at=NULL WHERE chassis=?")
            ->execute([$custName, $custPhone, $custEmail, $spUser['username'], $chassis]);
        // Fresh PDI cycle for this chassis — clear out any stale checklist/gatepass from a prior cycle
        db()->prepare('DELETE FROM delivery_checklist WHERE chassis=?')->execute([$chassis]);
        db()->prepare('DELETE FROM gatepasses WHERE chassis=?')->execute([$chassis]);
        db()->prepare("INSERT INTO pdi_inspection(chassis,model,branch,cust_name,cust_phone,cust_email,requested_by,requested_at,status,items_json,pdi_done_by)
                        VALUES(?,?,?,?,?,?,?,NOW(),?,'[]','')
                        ON DUPLICATE KEY UPDATE
                            model=VALUES(model), branch=VALUES(branch), cust_name=VALUES(cust_name),
                            cust_phone=VALUES(cust_phone), cust_email=VALUES(cust_email),
                            requested_by=VALUES(requested_by), requested_at=NOW(), status=VALUES(status),
                            battery_check=0, engine_oil_check=0, brakes_check=0, tyres_check=0, chain_lubrication=0,
                            lights_indicators=0, mirrors_check=0, fuel_level_check=0, chassis_match=0,
                            physical_damage_ok=0, toolkit_check=0, remarks='', inspected_by='', inspected_at=NULL,
                            items_json='[]', pdi_done_by=''")
            ->execute([$chassis, $stk['model'], $stk['branch'], $custName, $custPhone, $custEmail, $_SESSION['name'] ?? '', 'pending']);
        db()->commit();
    } catch (\Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jerr('Could not start PDI: ' . $e->getMessage());
    }
    add_audit('PDI Requested', "Chassis: $chassis | Customer: $custName / $custPhone | Salesperson: {$spUser['name']}");
    jout(['ok'=>true]);
}

// Release a chassis back to available stock (customer backed out, wrong pick, etc.)
if ($action === 'release_pdi_reservation') {
    require_role(['pdi','admin','branch_manager']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $chassis = trim($d['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    $st = db()->prepare("SELECT status FROM stock WHERE chassis=?");
    $st->execute([$chassis]);
    $status = $st->fetchColumn();
    if ($status === false) jerr('Chassis not found.');
    if ($status === 'delivered' || $status === 'sold') jerr('This vehicle has already been delivered/sold and cannot be released.', 400);

    try {
        db()->beginTransaction();
        db()->prepare("UPDATE stock SET status='available', interested_cust_name='', interested_cust_phone='', interested_cust_email='', assigned_salesperson=NULL, pdi_delivery_status='', delivered_at=NULL WHERE chassis=?")
            ->execute([$chassis]);
        db()->prepare('DELETE FROM pdi_inspection WHERE chassis=?')->execute([$chassis]);
        db()->prepare('DELETE FROM delivery_checklist WHERE chassis=?')->execute([$chassis]);
        db()->prepare('DELETE FROM gatepasses WHERE chassis=?')->execute([$chassis]);
        db()->prepare('DELETE FROM delivery_followups WHERE chassis=?')->execute([$chassis]);
        db()->commit();
    } catch (\Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jerr('Could not release chassis: ' . $e->getMessage());
    }
    add_audit('PDI Reservation Released', "Chassis: $chassis");
    jout(['ok'=>true]);
}

if ($action === 'get_pdi_queue') {
    require_role(['pdi','admin','branch_manager']);
    $sql = "SELECT s.chassis, s.model, s.branch, s.status AS stock_status,
                   s.interested_cust_name, s.interested_cust_phone, s.interested_cust_email,
                   s.assigned_salesperson, u.name AS assigned_salesperson_name,
                   p.status AS pdi_status, p.inspected_by, p.inspected_at, p.requested_by, p.requested_at
            FROM stock s
            JOIN pdi_inspection p ON p.chassis = s.chassis
            LEFT JOIN users u ON u.username = s.assigned_salesperson
            WHERE s.status = 'reserved'";
    $params = [];
    if ($_SESSION['role'] === 'branch_manager') { $sql .= " AND s.branch=?"; $params[] = $_SESSION['branch']; }
    $sql .= " ORDER BY (p.status='completed') ASC, p.requested_at DESC LIMIT 200";
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'get_pdi') {
    require_auth();
    $chassis = trim($_GET['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    $st = db()->prepare('SELECT * FROM pdi_inspection WHERE chassis=?');
    $st->execute([$chassis]);
    $row = $st->fetch();
    jout($row ?: ['chassis'=>$chassis,'status'=>'pending']);
}

if ($action === 'save_pdi') {
    require_role(['pdi','admin']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $chassis = trim($d['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    $st = db()->prepare("SELECT status FROM stock WHERE chassis=?");
    $st->execute([$chassis]);
    $stockStatus = $st->fetchColumn();
    if ($stockStatus !== 'reserved') jerr('This chassis has no active PDI request. Start a PDI request first.', 400);

    // items_json holds the full Annexure 3 checklist: [{section,item,ok}, ...]
    $itemsRaw = $d['items_json'] ?? '[]';
    $items = is_string($itemsRaw) ? json_decode($itemsRaw, true) : $itemsRaw;
    if (!is_array($items) || !count($items)) jerr('Checklist items are required.');

    $allChecked = true;
    $clean = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $item = trim((string) ($it['item'] ?? ''));
        if ($item === '') continue;
        $section = trim((string) ($it['section'] ?? ''));
        $ok = !empty($it['ok']);
        if (!$ok) $allChecked = false;
        $clean[] = ['section' => $section, 'item' => $item, 'ok' => $ok];
    }
    if (!count($clean)) jerr('Checklist items are required.');

    $remarks = trim($d['remarks'] ?? '');
    $status = $allChecked ? 'completed' : 'pending';
    $inspectedBy = $allChecked ? ($_SESSION['name'] ?? '') : '';

    $sql = 'UPDATE pdi_inspection SET
                items_json=?, remarks=?, status=?, inspected_by=?, pdi_done_by=?,
                inspected_at=' . ($allChecked ? 'NOW()' : 'NULL') . '
            WHERE chassis=?';
    db()->prepare($sql)->execute([
        json_encode($clean), $remarks, $status, $inspectedBy, $inspectedBy, $chassis,
    ]);
    add_audit('PDI Checklist Saved', "Chassis: $chassis | Status: $status");
    jout(['ok'=>true, 'status'=>$status]);
}

// ── DELIVERY CHECKLIST (Salesperson) — unlocks after PDI is OK ──
if ($action === 'get_delivery_queue') {
    require_role(['salesperson','admin','branch_manager','gm_sales','director']);
    $sql = "SELECT s.chassis, s.model, s.branch, s.status AS stock_status,
                   s.interested_cust_name, s.interested_cust_phone, s.interested_cust_email,
                   s.pdi_delivery_status, s.delivered_at,
                   s.assigned_salesperson, u.name AS assigned_salesperson_name,
                   c.status AS checklist_status, c.completed_at AS checklist_completed_at,
                   p.status AS pdi_status, p.requested_at
            FROM stock s
            JOIN pdi_inspection p ON p.chassis = s.chassis
            LEFT JOIN delivery_checklist c ON c.chassis = s.chassis
            LEFT JOIN users u ON u.username = s.assigned_salesperson
            WHERE s.status IN ('reserved','delivered')";
    $params = [];
    if ($_SESSION['role'] === 'branch_manager') { $sql .= " AND s.branch=?"; $params[] = $_SESSION['branch']; }
    // A salesperson only ever sees the chassis that were assigned to them at PDI time —
    // this is what routes each vehicle to that specific salesperson's portal.
    if ($_SESSION['role'] === 'salesperson') { $sql .= " AND s.assigned_salesperson=?"; $params[] = $_SESSION['username']; }
    $sql .= " ORDER BY (s.status='delivered') ASC, p.requested_at DESC LIMIT 200";
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'get_checklist') {
    require_auth();
    $chassis = trim($_GET['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    $st = db()->prepare('SELECT * FROM delivery_checklist WHERE chassis=?');
    $st->execute([$chassis]);
    $row = $st->fetch();
    jout($row ?: ['chassis'=>$chassis,'status'=>'pending']);
}

if ($action === 'save_checklist') {
    require_role(['salesperson','admin','branch_manager']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $chassis = trim($d['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    $stP = db()->prepare("SELECT status FROM pdi_inspection WHERE chassis=?");
    $stP->execute([$chassis]);
    $pdiStatus = $stP->fetchColumn();
    if ($pdiStatus !== 'completed') jerr('PDI (Pre-Delivery Inspection) has not been completed for this vehicle yet.', 400);

    $fields = ['doc_handover','care_celebration','customer_photo','cre_contact_saved',
               'vehicle_explained','accessories_handover','warranty_card','rsa_explained'];
    $vals = [];
    $allChecked = true;
    foreach ($fields as $f) { $v = !empty($d[$f]) ? 1 : 0; $vals[$f] = $v; if (!$v) $allChecked = false; }
    $sig = trim($d['customer_signature'] ?? '');
    $status = $allChecked ? 'completed' : 'pending';
    $completedBy = $allChecked ? ($_SESSION['name'] ?? '') : '';
    $sql = 'INSERT INTO delivery_checklist(chassis,doc_handover,care_celebration,customer_photo,cre_contact_saved,
                vehicle_explained,accessories_handover,warranty_card,rsa_explained,customer_signature,status,completed_by,completed_at)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,' . ($allChecked ? 'NOW()' : 'NULL') . ')
            ON DUPLICATE KEY UPDATE
                doc_handover=VALUES(doc_handover), care_celebration=VALUES(care_celebration),
                customer_photo=VALUES(customer_photo), cre_contact_saved=VALUES(cre_contact_saved),
                vehicle_explained=VALUES(vehicle_explained), accessories_handover=VALUES(accessories_handover),
                warranty_card=VALUES(warranty_card), rsa_explained=VALUES(rsa_explained),
                customer_signature=VALUES(customer_signature), status=VALUES(status),
                completed_by=VALUES(completed_by), completed_at=' . ($allChecked ? 'NOW()' : 'delivery_checklist.completed_at');
    db()->prepare($sql)->execute([
        $chassis, $vals['doc_handover'], $vals['care_celebration'], $vals['customer_photo'], $vals['cre_contact_saved'],
        $vals['vehicle_explained'], $vals['accessories_handover'], $vals['warranty_card'], $vals['rsa_explained'],
        $sig, $status, $completedBy,
    ]);
    add_audit('Delivery Checklist Saved', "Chassis: $chassis | Status: $status");
    jout(['ok'=>true, 'status'=>$status]);
}

// ── GATEPASS PORTAL — unlocks after Delivery Checklist is OK ──
if ($action === 'get_gatepass_queue') {
    require_role(['gatepass','admin','branch_manager']);
    $sql = "SELECT s.chassis, s.model, s.branch, s.status AS stock_status,
                   s.interested_cust_name, s.interested_cust_phone, s.interested_cust_email, s.delivered_at,
                   g.id AS gatepass_id, g.otp_verified, g.otp_sent_at, g.mail_sent, g.status AS gatepass_status,
                   EXISTS (
                       SELECT 1 FROM gatepass_details gd
                       WHERE gd.chassis = s.chassis AND TRIM(COALESCE(gd.customer_name,'')) <> ''
                   ) AS details_filled
            FROM stock s
            JOIN delivery_checklist c ON c.chassis = s.chassis AND c.status='completed'
            LEFT JOIN gatepasses g ON g.chassis = s.chassis AND g.id = (
                SELECT id FROM gatepasses g2 WHERE g2.chassis = s.chassis ORDER BY g2.created_at DESC LIMIT 1
            )
            WHERE s.status IN ('reserved','delivered')";
    $params = [];
    if (in_array($_SESSION['role'], ['gatepass', 'branch_manager'], true)) { $sql .= " AND s.branch=?"; $params[] = $_SESSION['branch']; }
    $sql .= " ORDER BY (s.status='delivered') ASC, s.pdi_delivery_status DESC LIMIT 200";
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

// Restricts a single-chassis Gate Pass action to the caller's own branch —
// applies to the 'gatepass' (branch gate security) role the same way branch_manager
// is already scoped everywhere else in this file. Admin/gm_sales/director are unrestricted.
function gp_enforce_branch(string $chassis): void {
    if (!in_array($_SESSION['role'] ?? '', ['gatepass', 'branch_manager'], true)) return;
    $st = db()->prepare('SELECT branch FROM stock WHERE chassis=?');
    $st->execute([$chassis]);
    $branch = $st->fetchColumn();
    if ($branch !== false && $branch !== $_SESSION['branch']) {
        jerr('This vehicle belongs to a different branch.', 403);
    }
}

// Field lists for the full Gate Pass document (gatepass_details table).
// Kept as constants so get/save stay in sync with the schema.
function gp_text_fields(): array {
    return [
        'model','delivery_reg_sr_no','chassis_no','engine_no','bajaj_invoice_no','temp_number',
        'our_invoice_no','selling_staff','staff_code','branch','bajaj_campaign_code','exchange_vehicle',
        'loyalty_card_no',
        'customer_name','father_husband_name','pan_no','aadhaar_no','address','po','ps','district',
        'state','pin_code','gstin','mobile','whatsapp','email','ir_no','nominee_name','relationship',
        'uf_with','ro_no','hp_file_no','pan_linked_aadhaar','pan_copy','aadhaar_copy',
        'customer_signature_name','finance_executive_name','sales_executive_name','delivery_executive_name',
    ];
}
function gp_amount_fields(): array {
    return [
        'bill_amount','less_finance_amount','balance_down_payment','less_exchange_value','net_down_payment',
        'documentation_charges','insurance','service_charges','registration_charges','accessories',
        'delight_kit','advance_emi','security_deposit','contingent_liabilities','amc_optional',
        'extended_warranty_optional','rsa_optional','addon_cover_optional','total_realisable',
        'scheme_discount','exchange_bonus','special_discount','additional_discount','net_realisable',
    ];
}

// Looks up the price list row for a vehicle — by SKU first (authoritative),
// falling back to an exact model-name match if no SKU is on file.
function gp_pricelist_lookup(string $sku, string $model): ?array {
    if ($sku) {
        $st = db()->prepare('SELECT ex_shm, ins FROM price_list WHERE sku=? AND active=1 LIMIT 1');
        $st->execute([$sku]);
        $row = $st->fetch();
        if ($row) return $row;
    }
    if ($model) {
        $st = db()->prepare('SELECT ex_shm, ins FROM price_list WHERE model=? AND active=1 LIMIT 1');
        $st->execute([$model]);
        $row = $st->fetch();
        if ($row) return $row;
    }
    return null;
}

// Bill Amount = raw Ex-Showroom Amount (price_list.ex_shm — before any discount) from the price list.
// Insurance = Insurance Amount from the price list.
// Registration Charges = price-list-derived registration formula used elsewhere
// in this app (see s-reg quotation field): 9% of ex-showroom + statutory/handling flat charge.
function gp_pricelist_amounts(array $plRow): array {
    $billAmount = (float) $plRow['ex_shm'];
    return [
        'bill_amount'          => $billAmount,
        'insurance'             => (float) $plRow['ins'],
        'registration_charges'  => round($billAmount * 0.09 + 2500, 2),
    ];
}

// Server-side authoritative recalculation of the derived Gate Pass amounts.
// Never trust client-submitted totals for a document that becomes a signed bill —
// always recompute from the underlying line items before it is stored/printed.
//   Balance Down Payment = Bill Amount - Finance Amount
//   Net Down Payment     = Balance Down Payment - Exchange Value
//   Total Realisable     = Net Down Payment + Documentation Charges + Insurance
//                         + Service Charges + Registration Charges + Accessories
//                         + Delight Kit + Advance EMI + Security Deposit
//                         + Contingent Liabilities + AMC + Extended Warranty
//                         + RSA + Add-On Cover
//   Net Realisable        = Total Realisable - (Scheme + Exchange + Special + Additional Discounts)
function gp_recalc_amounts(array $d): array {
    $n = fn($k) => (float) ($d[$k] ?? 0);

    // Balance Down Payment and Net Down Payment are user-editable fields — they are only
    // auto-suggested (bill - finance, and that minus exchange value) when not already
    // present/entered. Once a value has been supplied (by the user or a prior save), it
    // is respected as-is rather than being recomputed and overridden here.
    $balanceDownPayment = isset($d['balance_down_payment']) && $d['balance_down_payment'] !== ''
        ? $n('balance_down_payment')
        : $n('bill_amount') - $n('less_finance_amount');
    $netDownPayment = isset($d['net_down_payment']) && $d['net_down_payment'] !== ''
        ? $n('net_down_payment')
        : $balanceDownPayment - $n('less_exchange_value');

    $totalRealisable = $netDownPayment
        + $n('documentation_charges') + $n('insurance') + $n('service_charges')
        + $n('registration_charges') + $n('accessories') + $n('delight_kit')
        + $n('advance_emi') + $n('security_deposit') + $n('contingent_liabilities')
        + $n('amc_optional') + $n('extended_warranty_optional') + $n('rsa_optional')
        + $n('addon_cover_optional');

    $netRealisable = $totalRealisable
        - ($n('scheme_discount') + $n('exchange_bonus') + $n('special_discount') + $n('additional_discount'));

    $d['balance_down_payment'] = round($balanceDownPayment, 2);
    $d['net_down_payment']     = round($netDownPayment, 2);
    $d['total_realisable']     = round($totalRealisable, 2);
    $d['net_realisable']       = round($netRealisable, 2);
    return $d;
}

// Lets the Gate Pass form re-pull Bill Amount / Insurance / Registration Charges
// from the current price list on demand (e.g. after a price list update),
// without discarding any other details already entered for this chassis.
if ($action === 'get_gatepass_pricelist_amounts') {
    require_role(['gatepass', 'admin', 'branch_manager', 'salesperson']);
    $chassis = trim($_GET['chassis'] ?? $_REQUEST['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    gp_enforce_branch($chassis);
    $st = db()->prepare('SELECT sku, model FROM stock WHERE chassis=?');
    $st->execute([$chassis]);
    $stk = $st->fetch();
    if (!$stk) jerr('Chassis not found.', 404);
    $plRow = gp_pricelist_lookup($stk['sku'] ?? '', $stk['model'] ?? '');
    if (!$plRow) jerr('No matching price list entry found for this vehicle model.', 404);
    jout(gp_pricelist_amounts($plRow));
}

if ($action === 'get_gatepass_details') {
    require_role(['gatepass','admin','branch_manager','salesperson']);
    $chassis = trim($_GET['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    gp_enforce_branch($chassis);

    $st = db()->prepare('SELECT * FROM gatepass_details WHERE chassis=?');
    $st->execute([$chassis]);
    $details = $st->fetch();

    // Engine No. is authoritative from stock (entered at stock-in / import time),
    // keyed by chassis — always sync it in, whether or not a Gate Pass doc already exists.
    $sE = db()->prepare('SELECT engine_no FROM stock WHERE chassis=?');
    $sE->execute([$chassis]);
    $stockEngineNo = trim((string) $sE->fetchColumn());

    // Salesperson Name ("Selling Staff") and sale Date are authoritative from the
    // booking/sales record for this chassis — always sync the salesperson in, whether
    // or not a Gate Pass doc already exists.
    $sSP = db()->prepare('SELECT salesperson, date FROM sales WHERE chassis=? ORDER BY created_at DESC LIMIT 1');
    $sSP->execute([$chassis]);
    $saleRow = $sSP->fetch();
    $bookingSalesperson = trim((string) ($saleRow['salesperson'] ?? ''));
    $bookingSaleDate     = trim((string) ($saleRow['date'] ?? ''));

    // Fallback: if this chassis hasn't been booked as a formal sale yet, use the
    // salesperson it was routed to at PDI time (stock.assigned_salesperson), and
    // default the date to today — so Selling Staff / Date are never left blank.
    if ($bookingSalesperson === '') {
        $sAS = db()->prepare('SELECT u.name FROM stock s LEFT JOIN users u ON u.username = s.assigned_salesperson WHERE s.chassis=?');
        $sAS->execute([$chassis]);
        $bookingSalesperson = trim((string) $sAS->fetchColumn());
    }
    if ($bookingSaleDate === '') {
        $bookingSaleDate = date('Y-m-d');
    }

    if (!$details) {
        // No Gate Pass document started yet — prefill what we already know from stock.
        $sS = db()->prepare('SELECT sku, model, branch, interested_cust_name, interested_cust_phone, interested_cust_email FROM stock WHERE chassis=?');
        $sS->execute([$chassis]);
        $stk = $sS->fetch() ?: [];
        $details = array_fill_keys(array_merge(gp_text_fields(), gp_amount_fields()), '');
        foreach (gp_amount_fields() as $f) $details[$f] = 0;
        $details['chassis']            = $chassis;
        $details['chassis_no']         = $chassis;
        $details['engine_no']          = $stockEngineNo;
        $details['selling_staff']      = $bookingSalesperson;
        $details['model']              = $stk['model'] ?? '';
        $details['branch']             = $stk['branch'] ?? '';
        $details['customer_name']      = $stk['interested_cust_name'] ?? '';
        $details['mobile']             = $stk['interested_cust_phone'] ?? '';
        $details['email']              = $stk['interested_cust_email'] ?? '';
        $details['exchange_vehicle']   = 'No';
        $details['temp_number']        = 'BR01A0030TC';
        $details['pan_linked_aadhaar'] = 'Yes';
        $details['pan_copy']           = 'Yes';
        $details['aadhaar_copy']       = 'Yes';
        $details['customer_declaration'] = '';
        $details['invoice_date']       = $bookingSaleDate ?: null;
        $details['sales_executive_name'] = $bookingSalesperson;

        // Pull Bill Amount (Ex-Showroom), Insurance and Registration Charges from the
        // price list for this vehicle so the Gate Pass opens pre-filled and in sync
        // with the current price list, rather than requiring manual entry.
        $plRow = gp_pricelist_lookup($stk['sku'] ?? '', $stk['model'] ?? '');
        if ($plRow) {
            $amounts = gp_pricelist_amounts($plRow);
            $details['bill_amount']          = $amounts['bill_amount'];
            $details['insurance']            = $amounts['insurance'];
            $details['registration_charges'] = $amounts['registration_charges'];
            // Seed the derived totals too (no finance/exchange/other charges entered yet).
            $details = gp_recalc_amounts($details);
        }
    } else {
        // A Gate Pass doc already exists.
        if ($stockEngineNo !== '') {
            // Keep Engine No. in sync with stock (the authoritative source)
            // unless stock simply has nothing recorded for it.
            $details['engine_no'] = $stockEngineNo;
        }
        // Auto-fill Salesperson Name and invoice Date from the booking record whenever
        // they haven't already been filled in on the Gate Pass (never overwrite a value
        // that's already been set/edited).
        if ($bookingSalesperson !== '' && trim((string) ($details['selling_staff'] ?? '')) === '') {
            $details['selling_staff'] = $bookingSalesperson;
        }
        if ($bookingSaleDate !== '' && empty($details['invoice_date'])) {
            $details['invoice_date'] = $bookingSaleDate;
        }

        // Temporary Number is a fixed value across all Gate Passes — backfill it
        // on older records that were saved before this was introduced, but never
        // overwrite one that's already been set (in case it was intentionally changed).
        if (trim((string) ($details['temp_number'] ?? '')) === '') {
            $details['temp_number'] = 'BR01A0030TC';
        }

        // Auto-fetch Bill Amount / Insurance / Registration Charges from the price
        // list whenever they haven't been filled in yet (still 0), so opening an
        // existing Gate Pass also auto-syncs from price_list — not just brand-new
        // ones. Never overwrites values that have already been set/edited.
        $needsBill = (float) ($details['bill_amount'] ?? 0) == 0;
        $needsIns  = (float) ($details['insurance'] ?? 0) == 0;
        $needsReg  = (float) ($details['registration_charges'] ?? 0) == 0;
        if ($needsBill || $needsIns || $needsReg) {
            $sS = db()->prepare('SELECT sku, model FROM stock WHERE chassis=?');
            $sS->execute([$chassis]);
            $stk = $sS->fetch() ?: [];
            $plRow = gp_pricelist_lookup($stk['sku'] ?? '', $stk['model'] ?? '');
            if ($plRow) {
                $amounts = gp_pricelist_amounts($plRow);
                if ($needsBill) $details['bill_amount']          = $amounts['bill_amount'];
                if ($needsIns)  $details['insurance']            = $amounts['insurance'];
                if ($needsReg)  $details['registration_charges'] = $amounts['registration_charges'];
                $details = gp_recalc_amounts($details);
            }
        }
    }

    $pSt = db()->prepare('SELECT id,mr_no,payment_date,branch,payment_mode,payment_ref,amount FROM gatepass_payments WHERE chassis=? ORDER BY sort_order,id');
    $pSt->execute([$chassis]);
    $payments = $pSt->fetchAll();

    jout(['details' => $details, 'payments' => $payments]);
}

if ($action === 'save_gatepass_details') {
    require_role(['gatepass','admin','branch_manager','salesperson']);
    $d = json_decode(file_get_contents('php://input'), true) ?? [];
    $chassis = trim($d['chassis'] ?? '');
    if (!$chassis) jerr('chassis required');
    gp_enforce_branch($chassis);
    $st = db()->prepare('SELECT chassis FROM stock WHERE chassis=?');
    $st->execute([$chassis]);
    if (!$st->fetch()) jerr('Chassis not found.', 404);

    $details = is_array($d['details'] ?? null) ? $d['details'] : [];

    // Validation per DDMS requirements.
    $aadhaar = trim((string) ($details['aadhaar_no'] ?? ''));
    if ($aadhaar !== '' && !preg_match('/^[0-9]{12}$/', $aadhaar)) {
        jerr('Aadhaar Number must be exactly 12 numeric digits.');
    }
    $pan = strtoupper(trim((string) ($details['pan_no'] ?? '')));
    if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)) {
        jerr('PAN Number must be in the format AAAAA9999A.');
    }
    $details['pan_no'] = $pan;
    $email = trim((string) ($details['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jerr('A valid Email Address is required.');
    }

    $vals = [];
    foreach (gp_text_fields() as $f) { $vals[$f] = trim((string)($details[$f] ?? '')); }
    $vals['temp_number'] = 'BR01A0030TC'; // fixed value on every Gate Pass — never client-editable
    foreach (gp_amount_fields() as $f) { $vals[$f] = is_numeric($details[$f] ?? null) ? (float)$details[$f] : 0; }
    $vals = gp_recalc_amounts($vals); // authoritative — overrides any client-computed totals
    $vals['invoice_date'] = !empty($details['invoice_date']) ? $details['invoice_date'] : null;
    $vals['customer_declaration'] = trim((string)($details['customer_declaration'] ?? ''));

    $allCols = array_merge(['chassis'], gp_text_fields(), ['invoice_date'], gp_amount_fields(), ['customer_declaration','updated_by']);
    $placeholders = implode(',', array_fill(0, count($allCols), '?'));
    $updateAssign = implode(',', array_map(fn($c) => "$c=VALUES($c)", array_diff($allCols, ['chassis'])));
    $sql = 'INSERT INTO gatepass_details(' . implode(',', $allCols) . ") VALUES($placeholders)
            ON DUPLICATE KEY UPDATE $updateAssign";
    $params = [$chassis];
    foreach (gp_text_fields() as $f) $params[] = $vals[$f];
    $params[] = $vals['invoice_date'];
    foreach (gp_amount_fields() as $f) $params[] = $vals[$f];
    $params[] = $vals['customer_declaration'];
    $params[] = $_SESSION['name'] ?? '';
    db()->prepare($sql)->execute($params);

    $payments = is_array($d['payments'] ?? null) ? $d['payments'] : [];
    db()->prepare('DELETE FROM gatepass_payments WHERE chassis=?')->execute([$chassis]);
    $insP = db()->prepare('INSERT INTO gatepass_payments(chassis,mr_no,payment_date,branch,payment_mode,payment_ref,amount,sort_order)
                            VALUES(?,?,?,?,?,?,?,?)');
    $order = 0;
    foreach ($payments as $p) {
        if (!is_array($p)) continue;
        $mrNo = trim((string)($p['mr_no'] ?? ''));
        $amount = is_numeric($p['amount'] ?? null) ? (float)$p['amount'] : 0;
        if ($mrNo === '' && $amount == 0 && trim((string)($p['payment_ref'] ?? '')) === '') continue; // skip fully-empty rows
        $insP->execute([
            $chassis, $mrNo, (!empty($p['payment_date']) ? $p['payment_date'] : null),
            trim((string)($p['branch'] ?? '')), trim((string)($p['payment_mode'] ?? '')),
            trim((string)($p['payment_ref'] ?? '')), $amount, $order++,
        ]);
    }

    add_audit('Gate Pass Details Saved', "Chassis: $chassis");
    jout(['ok' => true]);
}

if ($action === 'generate_gatepass') {
    require_role(['gatepass','admin','branch_manager']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $chassis = trim($d['chassis'] ?? '');
    $email   = trim($d['customer_email'] ?? '');
    if (!$chassis) jerr('chassis required');
    gp_enforce_branch($chassis);
    $st = db()->prepare('SELECT s.*, c.status AS checklist_status FROM stock s JOIN delivery_checklist c ON c.chassis=s.chassis WHERE s.chassis=?');
    $st->execute([$chassis]);
    $stk = $st->fetch();
    if (!$stk) jerr('Chassis not found.');
    if (($stk['checklist_status'] ?? '') !== 'completed') jerr('Salesperson delivery checklist is not complete yet.', 400);
    if ($stk['status'] === 'delivered') jerr('Vehicle already marked delivered.', 400);
    if ($email) { db()->prepare('UPDATE stock SET interested_cust_email=? WHERE chassis=?')->execute([$email, $chassis]); }
    else { $email = $stk['interested_cust_email']; }
    if (!$email) jerr('Customer email is required to send OTP.', 400);

    $otp = (string) random_int(100000, 999999);
    $gpId = 'GP' . time() . rand(100, 999);
    db()->prepare('INSERT INTO gatepasses(id,chassis,otp,otp_sent_at,customer_email,generated_by,mail_sent,status)
                    VALUES(?,?,?,NOW(),?,?,?,?)')
        ->execute([$gpId, $chassis, $otp, $email, $_SESSION['name'] ?? '', 0, 'pending']);
    $sent = send_otp_mail($email, $stk['interested_cust_name'] ?: 'Customer', $otp);
    if ($sent) db()->prepare('UPDATE gatepasses SET mail_sent=1 WHERE id=?')->execute([$gpId]);
    add_audit('Gatepass Generated', "Chassis: $chassis | Email: $email | Mail sent: " . ($sent ? 'yes' : 'no'));
    $resp = ['ok'=>true, 'gatepass_id'=>$gpId, 'mail_sent'=>$sent, 'email'=>$email];
    // If the email could not be dispatched (e.g. no SMTP configured on host), fall back to
    // showing the OTP to the gatepass operator so it can be relayed to the customer by phone.
    if (!$sent) $resp['fallback_otp'] = $otp;
    jout($resp);
}

if ($action === 'verify_gatepass_otp') {
    require_role(['gatepass','admin','branch_manager']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $chassis = trim($d['chassis'] ?? '');
    $otp     = trim($d['otp'] ?? '');
    if (!$chassis || !$otp) jerr('chassis and otp required');
    gp_enforce_branch($chassis);
    $st = db()->prepare('SELECT * FROM gatepasses WHERE chassis=? ORDER BY created_at DESC LIMIT 1');
    $st->execute([$chassis]);
    $gp = $st->fetch();
    if (!$gp) jerr('No gatepass generated for this chassis yet.', 404);
    if ($gp['otp_verified']) jerr('OTP already verified for this gatepass.', 400);
    if ($gp['otp'] !== $otp) jerr('Incorrect OTP.', 401);

    try {
        db()->beginTransaction();
        db()->prepare('UPDATE gatepasses SET otp_verified=1, verified_at=NOW(), status=? WHERE id=?')
            ->execute(['verified', $gp['id']]);
        db()->prepare("UPDATE stock SET status='delivered', pdi_delivery_status='delivered', delivered_at=NOW() WHERE chassis=?")
            ->execute([$chassis]);
        $stS = db()->prepare('SELECT model, branch, interested_cust_name, interested_cust_phone, interested_cust_email FROM stock WHERE chassis=?');
        $stS->execute([$chassis]);
        $stk = $stS->fetch();
        schedule_followups($chassis, $stk['model'] ?? '', $stk['branch'] ?? '',
            $stk['interested_cust_name'] ?? '', $stk['interested_cust_phone'] ?? '', $stk['interested_cust_email'] ?? '');
        db()->commit();
    } catch (\Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jerr('Verification failed: ' . $e->getMessage());
    }
    add_audit('OTP Verified — Vehicle Delivered', "Chassis: $chassis");
    jout(['ok'=>true]);
}

// ── AUTO FOLLOW-UP SCHEDULER (Telecaller D+24hrs & D+15, CRE D+25) ──
if ($action === 'get_followups') {
    require_role(['telecaller','cre','admin','gm_sales','director']);
    $role = in_array($_SESSION['role'], ['telecaller','cre'], true) ? $_SESSION['role'] : trim($_GET['role'] ?? '');
    $sql = "SELECT f.* FROM delivery_followups f WHERE 1=1";
    $params = [];
    if ($role !== '') { $sql .= " AND f.assigned_role=?"; $params[] = $role; }
    $sql .= " ORDER BY (f.status='pending') DESC, f.due_date ASC LIMIT 300";
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'complete_followup') {
    require_role(['telecaller','cre','admin']);
    $d = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id = (int) ($d['id'] ?? 0);
    if (!$id) jerr('id required');
    $remarks   = trim($d['remarks'] ?? '');
    $checklist = $d['checklist'] ?? null; // structured checklist answers (per CRE/Telecaller checklist PDF)
    $checklistJson = $checklist !== null ? json_encode($checklist, JSON_UNESCAPED_UNICODE) : null;
    db()->prepare("UPDATE delivery_followups SET status='done', remarks=?, checklist_json=?, completed_by=?, completed_at=NOW() WHERE id=?")
        ->execute([$remarks, $checklistJson, $_SESSION['name'] ?? '', $id]);
    add_audit('Follow-up Completed', "Followup ID: $id | Remarks: $remarks");
    jout(['ok'=>true]);
}

if ($action === 'get_delivery_overview') {
    require_role(['admin','gm_sales','director']);
    $pdiPending       = (int) db()->query("SELECT COUNT(*) FROM pdi_inspection WHERE status!='completed'")->fetchColumn();
    $checklistPending = (int) db()->query("SELECT COUNT(*) FROM pdi_inspection p JOIN stock s ON s.chassis=p.chassis AND s.status='reserved' LEFT JOIN delivery_checklist c ON c.chassis=p.chassis WHERE p.status='completed' AND (c.status IS NULL OR c.status!='completed')")->fetchColumn();
    $readyForGatepass = (int) db()->query("SELECT COUNT(*) FROM stock s JOIN delivery_checklist c ON c.chassis=s.chassis AND c.status='completed' WHERE s.status='reserved'")->fetchColumn();
    $delivered        = (int) db()->query("SELECT COUNT(*) FROM stock WHERE status='delivered'")->fetchColumn();
    $followupsPending = (int) db()->query("SELECT COUNT(*) FROM delivery_followups WHERE status='pending'")->fetchColumn();
    $followupsOverdue = (int) db()->query("SELECT COUNT(*) FROM delivery_followups WHERE status='pending' AND due_date < CURDATE()")->fetchColumn();
    jout(compact('pdiPending','checklistPending','readyForGatepass','delivered','followupsPending','followupsOverdue'));
}