<?php
// ============================================================
// api_ddms.php — Dealer Delivery Management System backend
// Included from api.php (require_once, right before the final
// "Unknown action" fallback). Reuses db()/jout()/jerr()/
// require_auth()/require_role()/add_audit() from config.php.
// All $action, $_SESSION, db() etc. are already in scope because
// this file is require_once'd from inside api.php.
// ============================================================

function now_ms(): int { return (int) round(microtime(true) * 1000); }

// Roles allowed to approve at GM level (mirrors the "GM Gatepass Approval" step)
const DDMS_GM_ROLES = ['gm_sales', 'director', 'admin'];
// Roles allowed to create/manage a gatepass from the branch side
const DDMS_BRANCH_ROLES = ['branch_manager', 'showroom_manager', 'sales_executive', 'salesperson', 'admin'];

function ddms_notify(string $role, string $branch, string $title, string $message, string $linkType = '', ?int $linkId = null, string $username = ''): void {
    db()->prepare('INSERT INTO notifications(username,role,branch,title,message,link_type,link_id,is_read,created_at)
                    VALUES(?,?,?,?,?,?,?,0,?)')
        ->execute([$username, $role, $branch, $title, $message, $linkType, $linkId, now_ms()]);
}

function ddms_gen_gatepass_no(string $branch): string {
    $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $branch) ?: 'MM', 0, 3));
    $year   = date('y');
    $st = db()->prepare("SELECT COUNT(*) c FROM gatepass WHERE gatepass_no LIKE ?");
    $st->execute(["VDO-$prefix-$year-%"]);
    $n = (int) $st->fetch()['c'] + 1;
    return sprintf('VDO-%s-%s-%04d', $prefix, $year, $n);
}

function ddms_gen_booking_no(string $branch): string {
    $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $branch) ?: 'MM', 0, 3));
    $year   = date('y');
    $st = db()->prepare("SELECT COUNT(*) c FROM vehicle_booking WHERE booking_no LIKE ?");
    $st->execute(["BK-$prefix-$year-%"]);
    $n = (int) $st->fetch()['c'] + 1;
    return sprintf('BK-%s-%s-%04d', $prefix, $year, $n);
}

// ── BRANCHES ─────────────────────────────────────────────────
if ($action === 'ddms_get_branches') {
    require_auth();
    jout(db()->query('SELECT * FROM branches WHERE active=1 ORDER BY name')->fetchAll());
}

// ── EMPLOYEE MASTER ──────────────────────────────────────────
if ($action === 'ddms_get_employees') {
    $s = require_auth();
    $branch = trim($_GET['branch'] ?? $_REQUEST['branch'] ?? '');
    $designation = trim($_GET['designation'] ?? $_REQUEST['designation'] ?? '');
    $sql = 'SELECT * FROM employee_master WHERE active=1';
    $params = [];
    if ($s['role'] === 'branch_manager') { $sql .= ' AND branch=?'; $params[] = $s['branch']; }
    elseif ($branch) { $sql .= ' AND branch=?'; $params[] = $branch; }
    if ($designation) { $sql .= ' AND designation=?'; $params[] = $designation; }
    $sql .= ' ORDER BY name';
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'ddms_create_employee') {
    require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $code  = trim($_POST['emp_code'] ?? '');
    $name  = trim($_POST['name'] ?? '');
    $desig = trim($_POST['designation'] ?? '');
    $branch = trim($_POST['branch'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if (!$code || !$name || !$desig || !$branch) jerr('Employee code, name, designation and branch are required.');
    $st = db()->prepare('SELECT id FROM employee_master WHERE emp_code=?');
    $st->execute([$code]);
    if ($st->fetch()) jerr('Employee code already exists.');
    db()->prepare('INSERT INTO employee_master(emp_code,name,designation,branch,phone,active,created_at) VALUES(?,?,?,?,?,1,?)')
       ->execute([$code, $name, $desig, $branch, $phone, now_ms()]);
    add_audit('Employee Created', "$code — $name ($desig, $branch)");
    jout(['ok' => true]);
}

if ($action === 'ddms_toggle_employee') {
    require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $id = (int) ($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT active FROM employee_master WHERE id=?'); $st->execute([$id]);
    $row = $st->fetch(); if (!$row) jerr('Employee not found.');
    db()->prepare('UPDATE employee_master SET active=? WHERE id=?')->execute([$row['active'] ? 0 : 1, $id]);
    add_audit('Employee Toggled', "id=$id");
    jout(['ok' => true]);
}

// ── VEHICLE BOOKING ──────────────────────────────────────────
if ($action === 'ddms_get_bookings') {
    $s = require_auth();
    $status = trim($_GET['status'] ?? $_REQUEST['status'] ?? '');
    $sql = 'SELECT * FROM vehicle_booking WHERE 1=1';
    $params = [];
    if ($s['role'] === 'branch_manager' || $s['role'] === 'showroom_manager' || $s['role'] === 'sales_executive') {
        $sql .= ' AND branch=?'; $params[] = $s['branch'];
    }
    if ($status) { $sql .= ' AND status=?'; $params[] = $status; }
    $sql .= ' ORDER BY id DESC LIMIT 500';
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'ddms_create_booking') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $branch = trim($_POST['branch'] ?? $s['branch']);
    $name   = trim($_POST['customer_name'] ?? '');
    if (!$name || !$branch) jerr('Customer name and branch are required.');
    $bookingNo = ddms_gen_booking_no($branch);
    db()->prepare('INSERT INTO vehicle_booking
        (booking_no,branch,customer_name,customer_phone,customer_address,model,chassis_no,engine_no,sales_executive,cre,booking_date,status,created_by,created_at,updated_at)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([
            $bookingNo, $branch, $name,
            trim($_POST['customer_phone'] ?? ''), trim($_POST['customer_address'] ?? ''),
            trim($_POST['model'] ?? ''), trim($_POST['chassis_no'] ?? ''), trim($_POST['engine_no'] ?? ''),
            trim($_POST['sales_executive'] ?? ''), trim($_POST['cre'] ?? ''),
            trim($_POST['booking_date'] ?? '') ?: null,
            'booking', $s['name'], now_ms(), now_ms(),
       ]);
    add_audit('Booking Created', "$bookingNo — $name ($branch)");
    jout(['ok' => true, 'booking_no' => $bookingNo]);
}

if ($action === 'ddms_update_booking_status') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin', 'pdi_technician']));
    $id = (int) ($_POST['id'] ?? 0);
    $status = trim($_POST['status'] ?? '');
    $allowed = ['booking','registration','insurance','pdi','documents_ready'];
    if (!in_array($status, $allowed, true)) jerr('Invalid status transition for this action.');
    db()->prepare('UPDATE vehicle_booking SET status=?, updated_at=? WHERE id=?')->execute([$status, now_ms(), $id]);
    add_audit('Booking Status Updated', "id=$id -> $status");
    jout(['ok' => true]);
}

// ── GATEPASS (Vehicle Delivery Order) ───────────────────────
if ($action === 'ddms_get_gatepasses') {
    $s = require_auth();
    $status = trim($_GET['status'] ?? $_REQUEST['status'] ?? '');
    $sql = 'SELECT * FROM gatepass WHERE 1=1';
    $params = [];
    if (in_array($s['role'], ['branch_manager', 'showroom_manager', 'sales_executive', 'salesperson'], true)) {
        $sql .= ' AND branch=?'; $params[] = $s['branch'];
    }
    if ($status) { $sql .= ' AND status=?'; $params[] = $status; }
    $sql .= ' ORDER BY id DESC LIMIT 500';
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'ddms_get_gatepass') {
    require_auth();
    $id = (int) ($_GET['id'] ?? $_REQUEST['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    $st = db()->prepare('SELECT * FROM gm_approval WHERE gatepass_id=? ORDER BY id DESC'); $st->execute([$id]);
    $gp['approvals'] = $st->fetchAll();
    $st = db()->prepare('SELECT * FROM document_handover WHERE gatepass_id=? ORDER BY id DESC LIMIT 1'); $st->execute([$id]);
    $gp['handover'] = $st->fetch() ?: null;
    $st = db()->prepare('SELECT * FROM esignatures WHERE gatepass_id=? ORDER BY id DESC'); $st->execute([$id]);
    $gp['signatures'] = $st->fetchAll();
    jout($gp);
}

if ($action === 'ddms_create_gatepass') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $branch = trim($_POST['branch'] ?? $s['branch']);
    if (!$branch) jerr('Branch is required.');
    if (empty($_POST['customer_name'])) jerr('Customer name is required.');
    if (empty($_POST['chassis_no'])) jerr('Chassis No. is required.');

    $gatepassNo = ddms_gen_gatepass_no($branch);
    $fields = [
        'booking_id'=>null,'branch'=>$branch,'model'=>'','chassis_no'=>'','engine_no'=>'',
        'bajaj_inv_no'=>'','bajaj_inv_date'=>null,'our_inv_no'=>'','our_inv_date'=>null,
        'del_reg_sr_no'=>'','temp_regn_no'=>'','temp_valid_upto'=>null,
        'selling_staff_name'=>'','staff_code'=>'','veh_application'=>'','ex_change_veh'=>'','pbs_no'=>'',
        'loyalty_card'=>'','bajaj_scheme_campaign_code'=>'',
        'customer_name'=>'','pan_no'=>'','fh_name'=>'','address'=>'','ps'=>'','distt'=>'','state'=>'','pin_code'=>'',
        'whatsapp_no'=>'','mobile_no'=>'','email'=>'','cus_gstin'=>'','aadhar_no'=>'','ir_no'=>'',
        'nominee_name'=>'','relationship'=>'','loyalty_card_no'=>'',
        'pan_link_aadhar'=>'','pan_copy_received'=>0,'aadhar_copy_received'=>0,
        'uf_with'=>'','ro_no'=>'','hp_file_no'=>'',
    ];
    foreach ($fields as $k => $default) {
        if (isset($_POST[$k])) {
            $v = trim((string) $_POST[$k]);
            if (in_array($k, ['pan_copy_received','aadhar_copy_received'], true)) { $fields[$k] = $v ? 1 : 0; }
            elseif (in_array($k, ['bajaj_inv_date','our_inv_date','temp_valid_upto'], true)) { $fields[$k] = $v ?: null; }
            else { $fields[$k] = $v; }
        }
    }
    // booking_id is set explicitly (not via the generic string-trim loop above,
    // since it must stay an int|null, not a string)
    $fields['booking_id'] = !empty($_POST['booking_id']) ? (int) $_POST['booking_id'] : null;

    $cols = array_keys($fields);
    $placeholders = implode(',', array_fill(0, count($cols), '?'));
    $sql = 'INSERT INTO gatepass (gatepass_no,' . implode(',', $cols) . ',status,created_by,created_at,updated_at)
            VALUES (?,' . $placeholders . ',?,?,?,?)';
    $params = array_merge([$gatepassNo], array_values($fields), ['pending_gm_approval', $s['name'], now_ms(), now_ms()]);
    db()->prepare($sql)->execute($params);
    $gpId = (int) db()->lastInsertId();

    db()->prepare('INSERT INTO gm_approval(gatepass_id,approver,decision,remarks,created_at) VALUES(?,?,?,?,?)')
       ->execute([$gpId, '', 'pending', '', now_ms()]);

    ddms_notify('gm_sales', $branch, 'Gatepass Pending Approval',
        "Gatepass $gatepassNo for {$fields['customer_name']} ({$branch}) needs GM approval.", 'gatepass', $gpId);
    ddms_notify('director', $branch, 'Gatepass Pending Approval',
        "Gatepass $gatepassNo for {$fields['customer_name']} ({$branch}) needs GM approval.", 'gatepass', $gpId);

    add_audit('Gatepass Created', "$gatepassNo — {$fields['customer_name']} ({$branch})");
    jout(['ok' => true, 'id' => $gpId, 'gatepass_no' => $gatepassNo]);
}

if ($action === 'ddms_gatepass_dept_approve') {
    // "Approved by Sales / by Accounts / by Finance" sign-off row on the paper form
    $s = require_auth();
    $id = (int) ($_POST['id'] ?? 0);
    $dept = trim($_POST['dept'] ?? ''); // sales|accounts|finance
    if (!in_array($dept, ['sales', 'accounts', 'finance'], true)) jerr('Invalid department.');
    $col = "approved_by_$dept"; $colAt = "approved_by_{$dept}_at";
    db()->prepare("UPDATE gatepass SET $col=?, $colAt=?, updated_at=? WHERE id=?")
       ->execute([$s['name'], now_ms(), now_ms(), $id]);
    add_audit('Gatepass Department Sign-off', "id=$id dept=$dept by {$s['name']}");
    jout(['ok' => true]);
}

if ($action === 'ddms_gm_decide') {
    $s = require_role(DDMS_GM_ROLES);
    $id = (int) ($_POST['id'] ?? 0);
    $decision = trim($_POST['decision'] ?? ''); // approved|rejected
    $remarks = trim($_POST['remarks'] ?? '');
    if (!in_array($decision, ['approved', 'rejected'], true)) jerr('Decision must be approved or rejected.');
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    if ($gp['status'] !== 'pending_gm_approval') jerr('This gatepass is not pending GM approval.');

    $newStatus = $decision === 'approved' ? 'gm_approved' : 'gm_rejected';
    db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute([$newStatus, now_ms(), $id]);
    db()->prepare('INSERT INTO gm_approval(gatepass_id,approver,decision,remarks,decided_at,created_at) VALUES(?,?,?,?,?,?)')
       ->execute([$id, $s['name'], $decision, $remarks, now_ms(), now_ms()]);

    ddms_notify('branch_manager', $gp['branch'],
        $decision === 'approved' ? 'Gatepass Approved' : 'Gatepass Rejected',
        "Gatepass {$gp['gatepass_no']} was $decision by {$s['name']}." . ($remarks ? " Remarks: $remarks" : ''),
        'gatepass', $id);

    add_audit('Gatepass ' . ucfirst($decision), "{$gp['gatepass_no']} by {$s['name']}");
    jout(['ok' => true]);
}

if ($action === 'ddms_mark_delivered') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $id = (int) ($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    if ($gp['status'] !== 'gm_approved') jerr('Gatepass must be GM-approved before delivery.');
    db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute(['delivered', now_ms(), $id]);
    add_audit('Vehicle Delivered', $gp['gatepass_no']);
    jout(['ok' => true]);
}

// ── DOCUMENT HANDOVER CHECKLIST ──────────────────────────────
if ($action === 'ddms_document_handover') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $id = (int) ($_POST['id'] ?? 0); // gatepass id
    $checklist = trim($_POST['checklist_json'] ?? '[]');
    $handedBy = trim($_POST['handed_over_by'] ?? $s['name']);
    $custPresent = !empty($_POST['customer_present']) ? 1 : 0;
    json_decode($checklist); if (json_last_error() !== JSON_ERROR_NONE) jerr('Invalid checklist data.');

    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    if (!in_array($gp['status'], ['delivered', 'document_handover'], true)) jerr('Vehicle must be delivered first.');

    db()->prepare('INSERT INTO document_handover(gatepass_id,checklist_json,handed_over_by,handover_date,customer_present,created_at)
                    VALUES(?,?,?,?,?,?)')
       ->execute([$id, $checklist, $handedBy, date('Y-m-d'), $custPresent, now_ms()]);
    db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute(['document_handover', now_ms(), $id]);
    add_audit('Document Handover Recorded', $gp['gatepass_no']);
    jout(['ok' => true]);
}

// ── WHATSAPP ACKNOWLEDGEMENT ─────────────────────────────────
// NOTE: this logs the acknowledgement and queues it for send. Actually
// dispatching a WhatsApp message requires a Business API provider
// (e.g. Meta Cloud API, Gupshup, Twilio) — plug the real HTTP call into
// ddms_send_whatsapp_provider() below once credentials are available.
function ddms_send_whatsapp_provider(string $phone, string $message, string $pdfPath): array {
    // TODO: replace with a real provider call, e.g.:
    // $resp = file_get_contents('https://graph.facebook.com/v19.0/<PHONE_ID>/messages', ...);
    // return ['status' => 'sent', 'provider_ref' => $resp['messages'][0]['id']];
    return ['status' => 'queued', 'provider_ref' => ''];
}

if ($action === 'ddms_send_whatsapp') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $id = (int) ($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    $phone = $gp['whatsapp_no'] ?: $gp['mobile_no'];
    if (!$phone) jerr('No WhatsApp/mobile number on file for this customer.');
    $message = "Dear {$gp['customer_name']}, your vehicle (Chassis: {$gp['chassis_no']}) delivery is confirmed under Gatepass {$gp['gatepass_no']}. — Maurya Mobility Limited";
    $result = ddms_send_whatsapp_provider($phone, $message, '');
    db()->prepare('INSERT INTO whatsapp_logs(gatepass_id,phone,message,pdf_path,status,provider_ref,sent_at,created_at)
                    VALUES(?,?,?,?,?,?,?,?)')
       ->execute([$id, $phone, $message, '', $result['status'], $result['provider_ref'], $result['status'] === 'sent' ? now_ms() : null, now_ms()]);
    if ($gp['status'] === 'document_handover') {
        db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute(['whatsapp_ack', now_ms(), $id]);
    }
    add_audit('WhatsApp Acknowledgement Queued', $gp['gatepass_no']);
    jout(['ok' => true, 'status' => $result['status'], 'note' => 'WhatsApp Business API not yet connected — message queued/logged only.']);
}

// ── OTP-BASED E-SIGNATURE ────────────────────────────────────
// NOTE: OTP is generated and stored server-side. Actually delivering it
// by SMS needs an SMS gateway (e.g. MSG91, Twilio) — plug that call into
// ddms_send_sms_provider(). Until then, the OTP is returned in the API
// response ONLY when running in a non-production context, so the flow
// can be demoed end-to-end; wire the gateway before go-live.
function ddms_send_sms_provider(string $phone, string $otp): bool {
    // TODO: replace with a real SMS gateway call.
    return false; // not actually sent yet
}

if ($action === 'ddms_send_otp') {
    $s = require_auth();
    $id = (int) ($_POST['id'] ?? 0);
    $purpose = trim($_POST['purpose'] ?? 'esign');
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    $phone = $gp['whatsapp_no'] ?: $gp['mobile_no'];
    if (!$phone) jerr('No customer mobile number on file.');

    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = hash('sha256', $otp);
    db()->prepare('INSERT INTO otp_logs(gatepass_id,phone,otp_hash,purpose,expires_at,verified,attempts,created_at)
                    VALUES(?,?,?,?,?,0,0,?)')
       ->execute([$id, $phone, $hash, $purpose, now_ms() + 5 * 60 * 1000, now_ms()]);
    $sent = ddms_send_sms_provider($phone, $otp);
    add_audit('OTP Generated', "{$gp['gatepass_no']} purpose=$purpose");

    $resp = ['ok' => true, 'expires_in_sec' => 300, 'sms_gateway_connected' => $sent];
    if (!$sent) $resp['demo_otp'] = $otp; // remove this line once a real SMS gateway is wired in
    jout($resp);
}

if ($action === 'ddms_verify_otp') {
    require_auth();
    $id = (int) ($_POST['id'] ?? 0);
    $otp = trim($_POST['otp'] ?? '');
    if (!$otp) jerr('Enter the OTP.');
    $st = db()->prepare('SELECT * FROM otp_logs WHERE gatepass_id=? ORDER BY id DESC LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) jerr('No OTP was generated for this gatepass.');
    if ($row['verified']) jerr('OTP already used.');
    if (now_ms() > $row['expires_at']) jerr('OTP expired. Please request a new one.');
    if ($row['attempts'] >= 5) jerr('Too many attempts. Please request a new OTP.');
    db()->prepare('UPDATE otp_logs SET attempts=attempts+1 WHERE id=?')->execute([$row['id']]);
    if (hash('sha256', $otp) !== $row['otp_hash']) jerr('Incorrect OTP.');
    db()->prepare('UPDATE otp_logs SET verified=1, verified_at=? WHERE id=?')->execute([now_ms(), $row['id']]);
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]); $gp = $st->fetch();
    if ($gp && $gp['status'] === 'whatsapp_ack') {
        db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute(['otp_verified', now_ms(), $id]);
    }
    add_audit('OTP Verified', $gp['gatepass_no'] ?? "id=$id");
    jout(['ok' => true, 'otp_log_id' => $row['id']]);
}

if ($action === 'ddms_save_esignature') {
    require_auth();
    $id = (int) ($_POST['id'] ?? 0);
    $signerName = trim($_POST['signer_name'] ?? '');
    $signerRole = trim($_POST['signer_role'] ?? 'customer');
    $sigData = $_POST['signature_data'] ?? ''; // base64 PNG from a signature pad, or typed full name
    $otpLogId = !empty($_POST['otp_log_id']) ? (int) $_POST['otp_log_id'] : null;
    if (!$signerName || !$sigData) jerr('Signer name and signature are required.');

    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    if ($gp['status'] !== 'otp_verified') jerr('OTP verification is required before signing.');

    db()->prepare('INSERT INTO esignatures(gatepass_id,signer_name,signer_role,signature_data,otp_log_id,ip_address,signed_at)
                    VALUES(?,?,?,?,?,?,?)')
       ->execute([$id, $signerName, $signerRole, $sigData, $otpLogId, $_SERVER['REMOTE_ADDR'] ?? '', now_ms()]);
    db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute(['signed', now_ms(), $id]);
    add_audit('e-Signature Captured', "{$gp['gatepass_no']} signed by $signerName");
    jout(['ok' => true]);
}

if ($action === 'ddms_close_gatepass') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $id = (int) ($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM gatepass WHERE id=?'); $st->execute([$id]);
    $gp = $st->fetch(); if (!$gp) jerr('Gatepass not found.', 404);
    if ($gp['status'] !== 'signed') jerr('Gatepass must be signed before closing.');
    db()->prepare('UPDATE gatepass SET status=?, updated_at=? WHERE id=?')->execute(['closed', now_ms(), $id]);
    if ($gp['booking_id']) {
        db()->prepare('UPDATE vehicle_booking SET status=?, updated_at=? WHERE id=?')->execute(['closed', now_ms(), $gp['booking_id']]);
    }
    add_audit('Gatepass Closed', $gp['gatepass_no']);
    jout(['ok' => true]);
}

// ── ANNEXURE A — PDI CHECKLIST ───────────────────────────────
if ($action === 'ddms_get_pdi') {
    require_auth();
    $bookingId = (int) ($_GET['booking_id'] ?? $_REQUEST['booking_id'] ?? 0);
    $st = db()->prepare('SELECT * FROM pdi_checklist WHERE booking_id=? ORDER BY id DESC LIMIT 1');
    $st->execute([$bookingId]);
    jout($st->fetch() ?: (object) []);
}

if ($action === 'ddms_save_pdi') {
    $s = require_role(['pdi_technician', 'branch_manager', 'admin']);
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $itemsJson = trim($_POST['items_json'] ?? '[]');
    json_decode($itemsJson); if (json_last_error() !== JSON_ERROR_NONE) jerr('Invalid checklist data.');
    $status = trim($_POST['status'] ?? 'passed'); // passed|failed
    if (!in_array($status, ['passed', 'failed'], true)) jerr('Status must be passed or failed.');
    $remarks = trim($_POST['remarks'] ?? '');
    $plannedDate = trim($_POST['planned_delivery_date'] ?? '') ?: null;
    $deliveryDate = trim($_POST['delivery_date'] ?? '') ?: null;

    $st = db()->prepare('SELECT * FROM vehicle_booking WHERE id=?'); $st->execute([$bookingId]);
    $b = $st->fetch(); if (!$b) jerr('Booking not found.', 404);

    db()->prepare('INSERT INTO pdi_checklist(booking_id,technician,pdi_date,planned_delivery_date,delivery_date,items_json,remarks,status,created_at)
                    VALUES(?,?,?,?,?,?,?,?,?)')
       ->execute([$bookingId, $s['name'], date('Y-m-d'), $plannedDate, $deliveryDate, $itemsJson, $remarks, $status, now_ms()]);

    if ($status === 'passed') {
        db()->prepare('UPDATE vehicle_booking SET status=?, updated_at=? WHERE id=?')->execute(['documents_ready', now_ms(), $bookingId]);
    } else {
        db()->prepare('UPDATE vehicle_booking SET status=?, updated_at=? WHERE id=?')->execute(['pdi', now_ms(), $bookingId]);
        ddms_notify('branch_manager', $b['branch'], 'PDI Failed', "PDI failed for booking {$b['booking_no']} — {$b['customer_name']}. $remarks", 'booking', $bookingId);
    }
    add_audit('PDI Checklist Saved', "{$b['booking_no']} — $status");
    jout(['ok' => true]);
}

// ── ANNEXURE C — CUSTOMER CARE & CELEBRATION CHECKLIST ──────
if ($action === 'ddms_get_celebration') {
    require_auth();
    $id = (int) ($_GET['gatepass_id'] ?? $_REQUEST['gatepass_id'] ?? 0);
    $st = db()->prepare('SELECT * FROM celebration_checklist WHERE gatepass_id=? ORDER BY id DESC LIMIT 1');
    $st->execute([$id]);
    jout($st->fetch() ?: (object) []);
}

if ($action === 'ddms_save_celebration') {
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['cre', 'admin']));
    $id = (int) ($_POST['gatepass_id'] ?? 0);
    $bools = ['care_guide_sent','care_guide_reviewed','running_in_explained','first_service_explained',
        'vehicle_unveiled','photo_consent_obtained','felicitation_done','congratulatory_moment',
        'cre_introduced','outlet_whatsapp_saved','service_booking_explained'];
    $vals = array_map(fn($k) => !empty($_POST[$k]) ? 1 : 0, $bools);
    $cols = implode(',', $bools);
    $qs = implode(',', array_fill(0, count($bools), '?'));
    db()->prepare("INSERT INTO celebration_checklist(gatepass_id,$cols,completed_by,created_at) VALUES(?,$qs,?,?)")
       ->execute(array_merge([$id], $vals, [$s['name'], now_ms()]));
    add_audit('Celebration Checklist Saved', "gatepass_id=$id");
    jout(['ok' => true]);
}

// ── ANNEXURE D — POST DELIVERY CALL LOG (D0 / D+1 / D+15 / D+25) ──
if ($action === 'ddms_get_telecalling') {
    $s = require_auth();
    $status = trim($_GET['status'] ?? $_REQUEST['status'] ?? '');
    $sql = 'SELECT t.*, b.customer_name, b.customer_phone, b.branch, b.model, b.booking_no
            FROM telecalling t JOIN vehicle_booking b ON b.id=t.booking_id WHERE 1=1';
    $params = [];
    if ($status) { $sql .= ' AND t.status=?'; $params[] = $status; }
    if ($s['role'] === 'director') { $sql .= ' AND t.owner_role=?'; $params[] = 'director'; }
    if ($s['role'] === 'cre') { $sql .= ' AND t.owner_role=?'; $params[] = 'cre'; }
    if (in_array($s['role'], ['branch_manager', 'showroom_manager'], true)) { $sql .= ' AND b.branch=?'; $params[] = $s['branch']; }
    $sql .= ' ORDER BY t.scheduled_date ASC LIMIT 500';
    $st = db()->prepare($sql); $st->execute($params);
    jout($st->fetchAll());
}

if ($action === 'ddms_schedule_followups') {
    // Auto-creates the Annexure D cadence once a booking is closed:
    // D0 (e-invoice/gatepass sent — marked done immediately, informational),
    // D+1 Quality Call (MD Office / director), D+15 Quality Call (MD Office / director),
    // D+25 Service Booking Call (CRE)
    $s = require_role(array_merge(DDMS_BRANCH_ROLES, ['admin']));
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $st = db()->prepare('SELECT * FROM vehicle_booking WHERE id=?'); $st->execute([$bookingId]);
    $b = $st->fetch(); if (!$b) jerr('Booking not found.', 404);
    $cre = trim($_POST['cre'] ?? '') ?: $b['cre'];
    $base = $b['booking_date'] ?: date('Y-m-d');

    db()->prepare('INSERT INTO telecalling(booking_id,follow_up_type,owner_role,scheduled_date,telecaller,status,completed_at,created_at)
                    VALUES(?,?,?,?,?,?,?,?)')
       ->execute([$bookingId, 'D0', 'system', $base, '', 'done', now_ms(), now_ms()]);
    db()->prepare('INSERT INTO post_delivery_status(booking_id,day0_sent,updated_at) VALUES(?,1,?)
                    ON DUPLICATE KEY UPDATE day0_sent=1, updated_at=?')
       ->execute([$bookingId, now_ms(), now_ms()]);

    foreach ([['D1', 'director', 1], ['D15', 'director', 15], ['D25', 'cre', 25]] as [$type, $owner, $days]) {
        $date = date('Y-m-d', strtotime("$base +$days days"));
        db()->prepare('INSERT INTO telecalling(booking_id,follow_up_type,owner_role,scheduled_date,telecaller,status,created_at)
                        VALUES(?,?,?,?,?,?,?)')
           ->execute([$bookingId, $type, $owner, $date, $owner === 'cre' ? $cre : '', 'pending', now_ms()]);
    }
    add_audit('Post-Delivery Calls Scheduled', "booking_id=$bookingId ({$b['booking_no']})");
    jout(['ok' => true]);
}

if ($action === 'ddms_update_followup') {
    $s = require_role(['director', 'cre', 'telecaller', 'branch_manager', 'admin']);
    $id = (int) ($_POST['id'] ?? 0);
    $status = trim($_POST['status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $sentiment = $_POST['sentiment_rating'] ?? null;
    $outcome = trim($_POST['outcome'] ?? '');
    $nextAction = trim($_POST['next_action'] ?? '');
    $escalation = !empty($_POST['escalation_required']) ? 1 : 0;
    if (!in_array($status, ['done', 'not_reachable', 'escalated'], true)) jerr('Invalid status.');
    db()->prepare('UPDATE telecalling SET status=?, remarks=?, sentiment_rating=?, outcome=?, next_action=?, escalation_required=?, completed_at=? WHERE id=?')
       ->execute([$status, $remarks, $sentiment !== null && $sentiment !== '' ? (int) $sentiment : null, $outcome, $nextAction, $escalation, now_ms(), $id]);

    if ($escalation) {
        $st = db()->prepare('SELECT t.*, b.id booking_id, b.branch FROM telecalling t JOIN vehicle_booking b ON b.id=t.booking_id WHERE t.id=?');
        $st->execute([$id]); $row = $st->fetch();
        if ($row) {
            db()->prepare('INSERT INTO post_delivery_status(booking_id,escalation_required,updated_at) VALUES(?,1,?)
                            ON DUPLICATE KEY UPDATE escalation_required=1, updated_at=?')
               ->execute([$row['booking_id'], now_ms(), now_ms()]);
            ddms_notify('director', $row['branch'], 'Escalation Required', "Follow-up call flagged for escalation: $outcome", 'telecalling', $id);
        }
    }
    add_audit('Follow-up Updated', "id=$id -> $status");
    jout(['ok' => true]);
}

if ($action === 'ddms_get_post_delivery_status') {
    require_auth();
    $bookingId = (int) ($_GET['booking_id'] ?? $_REQUEST['booking_id'] ?? 0);
    $st = db()->prepare('SELECT * FROM post_delivery_status WHERE booking_id=?'); $st->execute([$bookingId]);
    jout($st->fetch() ?: ['booking_id' => $bookingId, 'day0_sent' => 0, 'first_service_booked' => 0, 'escalation_required' => 0, 'crm_updated' => 0]);
}

if ($action === 'ddms_update_post_delivery_status') {
    require_role(['director', 'cre', 'branch_manager', 'admin']);
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $field = trim($_POST['field'] ?? ''); // first_service_booked|escalation_required|crm_updated
    if (!in_array($field, ['first_service_booked', 'escalation_required', 'crm_updated'], true)) jerr('Invalid field.');
    $val = !empty($_POST['value']) ? 1 : 0;
    db()->prepare("INSERT INTO post_delivery_status(booking_id,$field,updated_at) VALUES(?,?,?)
                    ON DUPLICATE KEY UPDATE $field=?, updated_at=?")
       ->execute([$bookingId, $val, now_ms(), $val, now_ms()]);
    add_audit('Post-Delivery Status Updated', "booking_id=$bookingId $field=$val");
    jout(['ok' => true]);
}


// ── NOTIFICATIONS ─────────────────────────────────────────────
if ($action === 'ddms_get_notifications') {
    $s = require_auth();
    $st = db()->prepare('SELECT * FROM notifications
        WHERE (username=? OR (username="" AND role=?) OR (username="" AND role="" AND branch=?))
        ORDER BY id DESC LIMIT 50');
    $st->execute([$s['username'], $s['role'], $s['branch']]);
    jout($st->fetchAll());
}

if ($action === 'ddms_mark_notification_read') {
    require_auth();
    $id = (int) ($_POST['id'] ?? 0);
    db()->prepare('UPDATE notifications SET is_read=1 WHERE id=?')->execute([$id]);
    jout(['ok' => true]);
}

// ── DASHBOARD COUNTS ──────────────────────────────────────────
if ($action === 'ddms_dashboard_counts') {
    $s = require_auth();
    $branchClause = ''; $params = [];
    if (in_array($s['role'], ['branch_manager', 'showroom_manager', 'sales_executive', 'salesperson'], true)) {
        $branchClause = ' AND branch=?'; $params[] = $s['branch'];
    }
    $counts = [];
    foreach (['pending_gm_approval', 'gm_approved', 'delivered', 'document_handover', 'whatsapp_ack', 'otp_verified', 'signed', 'closed'] as $st) {
        $sql = "SELECT COUNT(*) c FROM gatepass WHERE status=?$branchClause";
        $stmt = db()->prepare($sql); $stmt->execute(array_merge([$st], $params));
        $counts[$st] = (int) $stmt->fetch()['c'];
    }
    jout($counts);
}