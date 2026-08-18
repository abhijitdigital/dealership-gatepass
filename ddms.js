// ============================================================
// ddms.js — Dealer Delivery Management System (frontend module)
// Loaded by index.php via <script src="ddms.js"></script>,
// AFTER the main inline <script> block (it uses mmApi(), fmt(),
// SESSION, BRANCHES, showToast() etc. already defined there).
// Register with the shell by adding entries to NAV_CONFIG,
// PANEL_TITLES and the `renderers` map in index.php — see the
// three small patch snippets in ddms_integration_notes.md.
// ============================================================

let _ddmsBranches = [];
async function ddmsLoadBranches() {
  if (_ddmsBranches.length) return _ddmsBranches;
  try { _ddmsBranches = await mmApi('ddms_get_branches', {}, 'GET'); }
  catch (e) { _ddmsBranches = BRANCHES.map(b => ({ name: b })); }
  return _ddmsBranches;
}

function ddmsStatusBadge(status) {
  const map = {
    booking: 'b-gray', registration: 'b-gray', insurance: 'b-gray', pdi: 'b-gray',
    documents_ready: 'b-blue', gatepass_generated: 'b-blue',
    pending_gm_approval: 'b-amber', gm_approved: 'b-blue', gm_rejected: 'b-red',
    delivered: 'b-blue', document_handover: 'b-blue', whatsapp_ack: 'b-blue',
    otp_verified: 'b-blue', signed: 'b-green', closed: 'b-green',
  };
  const label = (status || '').replace(/_/g, ' ');
  return `<span class="badge ${map[status] || 'b-gray'}">${label}</span>`;
}

function ddmsLoading(pc, msg) {
  pc.innerHTML = `<div class="alert alert-info">⏳ ${msg || 'Loading…'}</div>`;
}

// ══════════════════════════════════════════════
// NEW GATEPASS (Vehicle Delivery Order form)
// ══════════════════════════════════════════════
async function renderDDMSGatepassNew() {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading branches…');
  const branches = await ddmsLoadBranches();
  const branchOpts = (SESSION.role === 'branch_manager' || SESSION.role === 'showroom_manager' || SESSION.role === 'sales_executive' || SESSION.role === 'salesperson'
    ? branches.filter(b => b.name === SESSION.branch)
    : branches).map(b => `<option>${b.name}</option>`).join('');

  pc.innerHTML = `
  <div class="card">
    <div class="card-hd"><div><div class="card-title">MAURYA MOBILITY LIMITED — Vehicle Delivery Order</div>
    <div class="card-sub">Fill exactly as per the physical gatepass slip. All fields optional except Branch, Customer Name and Chassis No.</div></div></div>

    <div class="section-head" style="font-weight:700;margin:6px 0 10px">Vehicle Details</div>
    <div class="form-row-3">
      <div class="fg"><label>Branch</label><select id="gp-branch">${branchOpts}</select></div>
      <div class="fg"><label>Model</label><input id="gp-model" placeholder="e.g. Pulsar N160"></div>
      <div class="fg"><label>Chassis No.</label><input id="gp-chassis_no" placeholder="Chassis No."></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Engine No.</label><input id="gp-engine_no"></div>
      <div class="fg"><label>Del. Reg. Sr. No.</label><input id="gp-del_reg_sr_no"></div>
      <div class="fg"><label>Temporary Regn. No.</label><input id="gp-temp_regn_no"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Temp. Valid Upto</label><input type="date" id="gp-temp_valid_upto"></div>
      <div class="fg"><label>Bajaj Inv. No.</label><input id="gp-bajaj_inv_no"></div>
      <div class="fg"><label>Bajaj Inv. Date</label><input type="date" id="gp-bajaj_inv_date"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Our Inv. No.</label><input id="gp-our_inv_no"></div>
      <div class="fg"><label>Our Inv. Date</label><input type="date" id="gp-our_inv_date"></div>
      <div class="fg"><label>Selling Staff Name</label><input id="gp-selling_staff_name"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Staff Code</label><input id="gp-staff_code"></div>
      <div class="fg"><label>Veh. Application <span class="fg-hint">(any 1 of 15)</span></label><input id="gp-veh_application"></div>
      <div class="fg"><label>Ex-Change Veh.</label><input id="gp-ex_change_veh"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>PBS No.</label><input id="gp-pbs_no"></div>
      <div class="fg"><label>Loyalty Card</label><input id="gp-loyalty_card"></div>
      <div class="fg"><label>Bajaj Scheme Campaign Code</label><input id="gp-bajaj_scheme_campaign_code"></div>
    </div>

    <div class="section-head" style="font-weight:700;margin:18px 0 10px">Name and Address of Customer / Hirer</div>
    <div class="form-row-3">
      <div class="fg"><label>Customer Name</label><input id="gp-customer_name"></div>
      <div class="fg"><label>PAN No.</label><input id="gp-pan_no"></div>
      <div class="fg"><label>F/H Name</label><input id="gp-fh_name"></div>
    </div>
    <div class="form-row">
      <div class="fg"><label>Address (At / P.O.)</label><input id="gp-address"></div>
      <div class="fg"><label>P.S.</label><input id="gp-ps"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Distt.</label><input id="gp-distt"></div>
      <div class="fg"><label>State</label><input id="gp-state"></div>
      <div class="fg"><label>Pin Code</label><input id="gp-pin_code"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Whatsapp No.</label><input id="gp-whatsapp_no"></div>
      <div class="fg"><label>Mobile No.</label><input id="gp-mobile_no"></div>
      <div class="fg"><label>E-mail</label><input id="gp-email"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Cus. GSTIN</label><input id="gp-cus_gstin"></div>
      <div class="fg"><label>Aadhar No.</label><input id="gp-aadhar_no"></div>
      <div class="fg"><label>IR No.</label><input id="gp-ir_no"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Nominee Name</label><input id="gp-nominee_name"></div>
      <div class="fg"><label>Relationship</label><input id="gp-relationship"></div>
      <div class="fg"><label>Loyalty Card No.</label><input id="gp-loyalty_card_no"></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Pan Card Linked with Aadhar?</label>
        <select id="gp-pan_link_aadhar"><option value="">— Select —</option><option value="Yes">Yes</option><option value="No">No</option></select>
      </div>
      <div class="fg" style="display:flex;align-items:flex-end;gap:16px;padding-bottom:10px">
        <label style="display:flex;align-items:center;gap:6px;margin:0;text-transform:none;font-size:13px;color:var(--text)"><input type="checkbox" id="gp-pan_copy_received" style="width:auto"> PAN Copy received</label>
        <label style="display:flex;align-items:center;gap:6px;margin:0;text-transform:none;font-size:13px;color:var(--text)"><input type="checkbox" id="gp-aadhar_copy_received" style="width:auto"> Aadhar Copy received</label>
      </div>
      <div class="fg"><label>Note</label><div class="fg-hint" style="margin-top:10px">Finance Dept. signature required only if vehicle is under Bajaj Auto Ltd.</div></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>U/F with</label><input id="gp-uf_with"></div>
      <div class="fg"><label>R.O. No.</label><input id="gp-ro_no"></div>
      <div class="fg"><label>HP File No.</label><input id="gp-hp_file_no"></div>
    </div>

    <div style="display:flex;gap:10px;margin-top:10px">
      <button class="btn btn-blue" onclick="submitDDMSGatepass()">Generate Gatepass</button>
      <button class="btn btn-outline" onclick="navigateTo('panel-ddms-gatepass-new','ddms-gatepass-new')">Reset</button>
    </div>
  </div>`;
}

async function submitDDMSGatepass() {
  const ids = ['branch','model','chassis_no','engine_no','del_reg_sr_no','temp_regn_no','temp_valid_upto',
    'bajaj_inv_no','bajaj_inv_date','our_inv_no','our_inv_date','selling_staff_name','staff_code',
    'veh_application','ex_change_veh','pbs_no','loyalty_card','bajaj_scheme_campaign_code',
    'customer_name','pan_no','fh_name','address','ps','distt','state','pin_code','whatsapp_no','mobile_no',
    'email','cus_gstin','aadhar_no','ir_no','nominee_name','relationship','loyalty_card_no',
    'pan_link_aadhar','uf_with','ro_no','hp_file_no'];
  const payload = {};
  ids.forEach(id => { const el = document.getElementById('gp-' + id); if (el) payload[id] = el.value; });
  payload.pan_copy_received = document.getElementById('gp-pan_copy_received').checked ? '1' : '';
  payload.aadhar_copy_received = document.getElementById('gp-aadhar_copy_received').checked ? '1' : '';
  if (!payload.branch || !payload.customer_name || !payload.chassis_no) {
    showToast('Branch, Customer Name and Chassis No. are required.', 'error'); return;
  }
  try {
    const res = await mmApi('ddms_create_gatepass', payload);
    showToast('Gatepass ' + res.gatepass_no + ' generated — pending GM approval.', 'success');
    navigateTo('panel-ddms-gatepass-list', 'ddms-gatepass-list');
  } catch (e) { showToast(e.message || 'Could not create gatepass.', 'error'); }
}

// ══════════════════════════════════════════════
// GATEPASS REGISTER (list)
// ══════════════════════════════════════════════
async function renderDDMSGatepassList() {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading gatepass register…');
  let rows = [];
  try { rows = await mmApi('ddms_get_gatepasses', {}, 'GET'); } catch (e) { showToast(e.message, 'error'); }
  pc.innerHTML = `<div class="card"><div class="card-hd"><div class="card-title">Gatepass Register</div>
    <button class="btn btn-blue btn-sm" onclick="navigateTo('panel-ddms-gatepass-new','ddms-gatepass-new')">+ New Gatepass</button></div>
    <div class="tbl-scroll"><table class="mm-table"><thead><tr>
      <th>VDO Sr. No.</th><th>Branch</th><th>Customer</th><th>Chassis</th><th>Model</th><th>Status</th><th></th>
    </tr></thead><tbody>
    ${rows.length ? rows.map(r => `<tr>
      <td class="mono-cell">${r.gatepass_no}</td><td>${r.branch}</td><td>${r.customer_name || '—'}</td>
      <td class="mono-cell" style="font-size:11px">${r.chassis_no || '—'}</td><td style="font-size:12px">${r.model || '—'}</td>
      <td>${ddmsStatusBadge(r.status)}</td>
      <td><button class="btn btn-outline btn-xs" onclick="renderDDMSGatepassDetail(${r.id})">View</button></td>
    </tr>`).join('') : '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:20px">No gatepasses yet.</td></tr>'}
    </tbody></table></div></div>`;
}

// ══════════════════════════════════════════════
// GM APPROVAL QUEUE
// ══════════════════════════════════════════════
async function renderDDMSGMApproval() {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading approval queue…');
  let rows = [];
  try { rows = await mmApi('ddms_get_gatepasses', { status: 'pending_gm_approval' }, 'GET'); } catch (e) { showToast(e.message, 'error'); }
  pc.innerHTML = `${rows.length ? `<div class="alert alert-warn">⏳ <b>${rows.length}</b> gatepass(es) awaiting your approval.</div>` : '<div class="alert alert-success">No pending gatepass approvals.</div>'}
  ${rows.map(r => `<div class="card" style="border-top:3px solid var(--amber)">
    <div class="card-hd"><div><div class="card-title">${r.gatepass_no} — ${r.customer_name || '—'} (${r.branch})</div>
    <div class="card-sub">Model: ${r.model || '—'} | Chassis: ${r.chassis_no || '—'}</div></div>${ddmsStatusBadge(r.status)}</div>
    <div class="fg"><label>Remarks (optional)</label><input id="gm-remarks-${r.id}" placeholder="Note to branch..."></div>
    <div style="display:flex;gap:10px">
      <button class="btn btn-green" onclick="ddmsGmDecide(${r.id},'approved')">✓ Approve</button>
      <button class="btn btn-red" onclick="ddmsGmDecide(${r.id},'rejected')">✗ Reject</button>
      <button class="btn btn-outline" onclick="renderDDMSGatepassDetail(${r.id})">View Full Slip</button>
    </div>
  </div>`).join('')}`;
}

async function ddmsGmDecide(id, decision) {
  const remarks = document.getElementById('gm-remarks-' + id)?.value || '';
  try {
    await mmApi('ddms_gm_decide', { id, decision, remarks });
    showToast('Gatepass ' + decision + '.', 'success');
    renderDDMSGMApproval();
  } catch (e) { showToast(e.message, 'error'); }
}

// ══════════════════════════════════════════════
// GATEPASS DETAIL — dept sign-off, delivery, handover,
// WhatsApp, OTP e-sign, close — mirrors the paper slip's
// three sections (VDO / Delivery confirmation / Satisfaction Note)
// ══════════════════════════════════════════════
async function renderDDMSGatepassDetail(id) {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading gatepass…');
  let gp;
  try { gp = await mmApi('ddms_get_gatepass', { id }, 'GET'); } catch (e) { showToast(e.message, 'error'); return; }

  const canGM = ['gm_sales', 'director', 'admin'].includes(SESSION.role);
  const canBranch = ['branch_manager', 'showroom_manager', 'sales_executive', 'salesperson', 'admin'].includes(SESSION.role);

  pc.innerHTML = `
  <div class="card">
    <div class="card-hd"><div><div class="card-title">${gp.gatepass_no}</div>
    <div class="card-sub">${gp.branch} — ${gp.customer_name || '—'}</div></div>${ddmsStatusBadge(gp.status)}</div>
    <div class="two-col">
      <table class="mm-table"><tbody>
        <tr><td>Model</td><td>${gp.model || '—'}</td></tr>
        <tr><td>Chassis No.</td><td class="mono-cell">${gp.chassis_no || '—'}</td></tr>
        <tr><td>Engine No.</td><td class="mono-cell">${gp.engine_no || '—'}</td></tr>
        <tr><td>Temp. Regn.</td><td>${gp.temp_regn_no || '—'}</td></tr>
        <tr><td>Selling Staff</td><td>${gp.selling_staff_name || '—'} ${gp.staff_code ? '(' + gp.staff_code + ')' : ''}</td></tr>
      </tbody></table>
      <table class="mm-table"><tbody>
        <tr><td>Mobile</td><td>${gp.mobile_no || '—'}</td></tr>
        <tr><td>WhatsApp</td><td>${gp.whatsapp_no || '—'}</td></tr>
        <tr><td>PAN</td><td>${gp.pan_no || '—'}</td></tr>
        <tr><td>Aadhar</td><td>${gp.aadhar_no || '—'}</td></tr>
        <tr><td>Address</td><td>${[gp.address, gp.ps, gp.distt, gp.state, gp.pin_code].filter(Boolean).join(', ') || '—'}</td></tr>
      </tbody></table>
    </div>
    <button class="btn btn-outline btn-sm" onclick="ddmsPrintGatepass(${gp.id})">🖨 Print VDO Slip</button>
  </div>

  <div class="card">
    <div class="card-hd"><div class="card-title">Department Sign-off</div></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      ${['sales', 'accounts', 'finance'].map(d => `
        <div style="border:1px solid var(--border2);border-radius:8px;padding:10px 14px;min-width:180px">
          <div style="font-size:11px;color:var(--muted);text-transform:uppercase;margin-bottom:6px">Approved by ${d}</div>
          ${gp['approved_by_' + d] ? `<span class="badge b-green">${gp['approved_by_' + d]}</span>` :
            `<button class="btn btn-outline btn-xs" onclick="ddmsDeptApprove(${gp.id},'${d}')">Sign off</button>`}
        </div>`).join('')}
    </div>
  </div>

  ${canGM && gp.status === 'pending_gm_approval' ? `
  <div class="card" style="border-top:3px solid var(--amber)">
    <div class="card-hd"><div class="card-title">GM Approval</div></div>
    <div class="fg"><label>Remarks</label><input id="gm-remarks-${gp.id}"></div>
    <div style="display:flex;gap:10px">
      <button class="btn btn-green" onclick="ddmsGmDecide(${gp.id},'approved').then(()=>renderDDMSGatepassDetail(${gp.id}))">✓ Approve</button>
      <button class="btn btn-red" onclick="ddmsGmDecide(${gp.id},'rejected').then(()=>renderDDMSGatepassDetail(${gp.id}))">✗ Reject</button>
    </div>
  </div>` : ''}

  ${canBranch && gp.status === 'gm_approved' ? `
  <div class="card"><div class="card-hd"><div class="card-title">Delivery</div></div>
    <button class="btn btn-blue" onclick="ddmsMarkDelivered(${gp.id})">Mark Vehicle Delivered</button>
  </div>` : ''}

  ${canBranch && ['delivered', 'document_handover'].includes(gp.status) ? `
  <div class="card"><div class="card-hd"><div class="card-title">Document Handover Checklist</div></div>
    ${['Tax Invoice handed over and explained', 'Form 20 shown and explained', 'Registration acknowledgement / Digital RC status shared',
       'Insurance policy and nominee details explained', 'Warranty / Extended Warranty documents explained', "Owner's Manual handed over",
       'Finance / Exchange closure documents handed over', 'Accessory Invoice handed over',
       'Registration Number and fitted HSRP visibly matched and shown to customer'].map((doc, i) => `
      <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;text-transform:none;font-size:13px"><input type="checkbox" id="doc-${i}" style="width:auto" data-doc="${doc}"> ${doc}</label>`).join('')}
    <div class="fg"><label>Handed Over By</label><input id="handover-by" value="${SESSION.name}"></div>
    <label style="display:flex;align-items:center;gap:8px;margin-bottom:10px;text-transform:none;font-size:13px"><input type="checkbox" id="cust-present" style="width:auto"> Customer present at handover</label>
    <button class="btn btn-blue" onclick="ddmsDocumentHandover(${gp.id})">Save Handover</button>
  </div>` : ''}

  ${canBranch && gp.status === 'document_handover' ? `
  <div class="card"><div class="card-hd"><div class="card-title">Customer Care &amp; Celebration Checklist</div></div>
    <div style="font-size:12px;color:var(--muted);text-transform:uppercase;margin-bottom:6px">Care guide</div>
    ${[['care_guide_sent','Maurya Bajaj Quick Care Guide sent on WhatsApp'],['care_guide_reviewed','Guide opened and reviewed with customer'],
       ['running_in_explained','Running-in kilometres / period explained'],['first_service_explained','First Service due date and kilometre limit explained']]
       .map(([k,l]) => `<label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;text-transform:none;font-size:13px"><input type="checkbox" id="cc-${k}" style="width:auto"> ${l}</label>`).join('')}
    <div style="font-size:12px;color:var(--muted);text-transform:uppercase;margin:14px 0 6px">Celebration</div>
    ${[['vehicle_unveiled','Vehicle unveiled to customer and family'],['photo_consent_obtained','Photo / Video consent obtained before capture'],
       ['felicitation_done','Garlanding / Sweets / Felicitation completed'],['congratulatory_moment','Congratulatory moment conducted']]
       .map(([k,l]) => `<label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;text-transform:none;font-size:13px"><input type="checkbox" id="cc-${k}" style="width:auto"> ${l}</label>`).join('')}
    <div style="font-size:12px;color:var(--muted);text-transform:uppercase;margin:14px 0 6px">CRE introduction</div>
    ${[['cre_introduced','CRE introduced to customer by name'],['outlet_whatsapp_saved',"Official outlet WhatsApp number saved on customer's phone"],
       ['service_booking_explained','Customer informed this number is for service booking and support']]
       .map(([k,l]) => `<label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;text-transform:none;font-size:13px"><input type="checkbox" id="cc-${k}" style="width:auto"> ${l}</label>`).join('')}
    <button class="btn btn-blue" style="margin-top:8px" onclick="ddmsSaveCelebration(${gp.id})">Save Checklist</button>
  </div>` : ''}

  ${canBranch && gp.status === 'document_handover' ? `
  <div class="card"><div class="card-hd"><div class="card-title">WhatsApp Acknowledgement</div></div>
    <div class="alert alert-info" style="margin-bottom:10px">Sends a delivery-confirmation WhatsApp message to the customer. WhatsApp Business API is not yet connected in this build — see ddms_integration_notes.md — so the message is logged/queued rather than actually delivered until that's wired in.</div>
    <button class="btn btn-blue" onclick="ddmsSendWhatsapp(${gp.id})">Send Acknowledgement</button>
  </div>` : ''}

  ${gp.status === 'whatsapp_ack' ? `
  <div class="card"><div class="card-hd"><div class="card-title">OTP Verification</div></div>
    <div class="alert alert-info" style="margin-bottom:10px">SMS gateway is not yet connected — the OTP is shown on screen for demo purposes. Wire a provider in <code>ddms_send_sms_provider()</code> before go-live.</div>
    <div class="form-row">
      <div class="fg"><button class="btn btn-outline" onclick="ddmsSendOtp(${gp.id})">Send OTP to Customer</button></div>
      <div class="fg"><label>Enter OTP</label><input id="otp-input"></div>
    </div>
    <button class="btn btn-blue" onclick="ddmsVerifyOtp(${gp.id})">Verify OTP</button>
  </div>` : ''}

  ${gp.status === 'otp_verified' ? `
  <div class="card"><div class="card-hd"><div class="card-title">Digital Signature — Satisfaction Note</div></div>
    <div class="alert alert-info" style="margin-bottom:10px">"I confirm having received one unit ${gp.model || ''}, Engine No. ${gp.engine_no || '____'}, Chassis No. ${gp.chassis_no || '____'} against my order in good condition, after requisite PDI. I am satisfied with the dealings of Maurya Mobility Ltd..."</div>
    <div class="form-row">
      <div class="fg"><label>Signer Name</label><input id="esign-name" value="${gp.customer_name || ''}"></div>
      <div class="fg"><label>Typed Signature (full name)</label><input id="esign-sig" placeholder="Type full name to sign"></div>
    </div>
    <button class="btn btn-blue" onclick="ddmsSaveEsign(${gp.id})">Confirm &amp; Sign</button>
  </div>` : ''}

  ${canBranch && gp.status === 'signed' ? `
  <div class="card"><div class="card-hd"><div class="card-title">Close Gatepass</div></div>
    <button class="btn btn-green" onclick="ddmsCloseGatepass(${gp.id})">Close — Delivery Complete</button>
  </div>` : ''}

  ${gp.status === 'closed' ? `<div class="alert alert-success">✓ This gatepass is closed. Delivery workflow complete.</div>` : ''}
  `;
}

async function ddmsDeptApprove(id, dept) {
  try { await mmApi('ddms_gatepass_dept_approve', { id, dept }); showToast(dept + ' sign-off saved.', 'success'); renderDDMSGatepassDetail(id); }
  catch (e) { showToast(e.message, 'error'); }
}
async function ddmsMarkDelivered(id) {
  try { await mmApi('ddms_mark_delivered', { id }); showToast('Marked delivered.', 'success'); renderDDMSGatepassDetail(id); }
  catch (e) { showToast(e.message, 'error'); }
}
async function ddmsDocumentHandover(id) {
  const checklist = Array.from(document.querySelectorAll('[id^="doc-"]')).map(el => ({ doc_name: el.dataset.doc, handed_over: el.checked }));
  const handed_over_by = document.getElementById('handover-by').value;
  const customer_present = document.getElementById('cust-present').checked ? '1' : '';
  try {
    await mmApi('ddms_document_handover', { id, checklist_json: JSON.stringify(checklist), handed_over_by, customer_present });
    showToast('Handover saved.', 'success'); renderDDMSGatepassDetail(id);
  } catch (e) { showToast(e.message, 'error'); }
}
async function ddmsSaveCelebration(gatepassId) {
  const keys = ['care_guide_sent','care_guide_reviewed','running_in_explained','first_service_explained',
    'vehicle_unveiled','photo_consent_obtained','felicitation_done','congratulatory_moment',
    'cre_introduced','outlet_whatsapp_saved','service_booking_explained'];
  const payload = { gatepass_id: gatepassId };
  keys.forEach(k => { payload[k] = document.getElementById('cc-' + k)?.checked ? '1' : ''; });
  try { await mmApi('ddms_save_celebration', payload); showToast('Checklist saved.', 'success'); }
  catch (e) { showToast(e.message, 'error'); }
}
async function ddmsSendWhatsapp(id) {
  try { const r = await mmApi('ddms_send_whatsapp', { id }); showToast(r.note || 'Queued.', 'success'); renderDDMSGatepassDetail(id); }
  catch (e) { showToast(e.message, 'error'); }
}
let _ddmsLastOtpDemo = null;
async function ddmsSendOtp(id) {
  try {
    const r = await mmApi('ddms_send_otp', { id, purpose: 'esign' });
    _ddmsLastOtpDemo = r.demo_otp || null;
    showToast(r.sms_gateway_connected ? 'OTP sent via SMS.' : ('Demo OTP: ' + r.demo_otp + ' (SMS gateway not connected yet)'), 'success');
  } catch (e) { showToast(e.message, 'error'); }
}
async function ddmsVerifyOtp(id) {
  const otp = document.getElementById('otp-input').value;
  try { await mmApi('ddms_verify_otp', { id, otp }); showToast('OTP verified.', 'success'); renderDDMSGatepassDetail(id); }
  catch (e) { showToast(e.message, 'error'); }
}
async function ddmsSaveEsign(id) {
  const signer_name = document.getElementById('esign-name').value;
  const signature_data = document.getElementById('esign-sig').value;
  if (!signature_data) { showToast('Type your full name to sign.', 'error'); return; }
  try {
    await mmApi('ddms_save_esignature', { id, signer_name, signer_role: 'customer', signature_data });
    showToast('Signed.', 'success'); renderDDMSGatepassDetail(id);
  } catch (e) { showToast(e.message, 'error'); }
}
async function ddmsCloseGatepass(id) {
  try {
    await mmApi('ddms_close_gatepass', { id });
    const gp = await mmApi('ddms_get_gatepass', { id }, 'GET');
    if (gp.booking_id) {
      try { await mmApi('ddms_schedule_followups', { booking_id: gp.booking_id, cre: gp.cre || '' }); }
      catch (e) { /* non-fatal — calls can be scheduled manually later */ }
    }
    showToast('Gatepass closed. Post-delivery calls scheduled.', 'success');
    renderDDMSGatepassList();
  } catch (e) { showToast(e.message, 'error'); }
}

function ddmsPrintGatepass(id) {
  mmApi('ddms_get_gatepass', { id }, 'GET').then(gp => {
    const w = window.open('', '_blank');
    w.document.write(`<html><head><title>${gp.gatepass_no}</title>
    <style>body{font-family:Arial,sans-serif;font-size:12px;padding:24px}h2,h3{text-align:center;margin:4px 0}
    table{width:100%;border-collapse:collapse;margin:10px 0}td,th{border:1px solid #333;padding:5px 8px}
    .hdr{text-align:center;margin-bottom:14px}</style></head><body>
    <div class="hdr"><h2>MAURYA MOBILITY LIMITED</h2><h3>VEHICLE DELIVERY ORDER</h3>
    <div>Branch: ${gp.branch} | VDO Sr. No.: ${gp.gatepass_no}</div></div>
    <table><tr><td>Model</td><td>${gp.model || ''}</td><td>Chassis No.</td><td>${gp.chassis_no || ''}</td></tr>
    <tr><td>Engine No.</td><td>${gp.engine_no || ''}</td><td>Temp. Regn.</td><td>${gp.temp_regn_no || ''}</td></tr>
    <tr><td>Selling Staff</td><td>${gp.selling_staff_name || ''}</td><td>Staff Code</td><td>${gp.staff_code || ''}</td></tr></table>
    <table><tr><td>Customer Name</td><td>${gp.customer_name || ''}</td><td>PAN No.</td><td>${gp.pan_no || ''}</td></tr>
    <tr><td>Address</td><td colspan="3">${[gp.address, gp.ps, gp.distt, gp.state, gp.pin_code].filter(Boolean).join(', ')}</td></tr>
    <tr><td>Mobile</td><td>${gp.mobile_no || ''}</td><td>Aadhar No.</td><td>${gp.aadhar_no || ''}</td></tr></table>
    <p style="margin-top:30px">Signature of Hirer / Customer: ____________________</p>
    <hr><h3>SATISFACTION NOTE</h3>
    <p>I confirm having received one unit ${gp.model || ''}, Engine No. ${gp.engine_no || ''}, Chassis No. ${gp.chassis_no || ''}
    against my order in good condition, after requisite PDI. I am satisfied with the dealings of Maurya Mobility Ltd.</p>
    <p style="margin-top:40px">Signature of Customer: ____________________</p>
    </body></html>`);
    w.document.close(); w.print();
  }).catch(e => showToast(e.message, 'error'));
}

// ══════════════════════════════════════════════
// EMPLOYEE MASTER
// ══════════════════════════════════════════════
async function renderDDMSEmployees() {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading employee master…');
  let rows = [];
  try { rows = await mmApi('ddms_get_employees', {}, 'GET'); } catch (e) { showToast(e.message, 'error'); }
  const branches = await ddmsLoadBranches();
  pc.innerHTML = `
  <div class="card"><div class="card-hd"><div class="card-title">Add Employee</div></div>
    <div class="form-row-3">
      <div class="fg"><label>Employee Code</label><input id="emp-code"></div>
      <div class="fg"><label>Name</label><input id="emp-name"></div>
      <div class="fg"><label>Designation</label><select id="emp-desig">
        <option value="sales_executive">Sales Executive</option><option value="cre">CRE</option>
        <option value="pdi_technician">PDI Technician</option><option value="telecaller">Telecaller</option>
        <option value="showroom_manager">Showroom Manager</option></select></div>
    </div>
    <div class="form-row-3">
      <div class="fg"><label>Branch</label><select id="emp-branch">${branches.map(b => `<option>${b.name}</option>`).join('')}</select></div>
      <div class="fg"><label>Phone</label><input id="emp-phone"></div>
      <div class="fg" style="display:flex;align-items:flex-end"><button class="btn btn-blue" onclick="ddmsCreateEmployee()">Add Employee</button></div>
    </div>
  </div>
  <div class="card"><div class="card-hd"><div class="card-title">Employee Master</div></div>
    <div class="tbl-scroll"><table class="mm-table"><thead><tr><th>Code</th><th>Name</th><th>Designation</th><th>Branch</th><th>Phone</th><th>Status</th><th></th></tr></thead><tbody>
    ${rows.length ? rows.map(e => `<tr><td class="mono-cell">${e.emp_code}</td><td>${e.name}</td><td>${e.designation.replace(/_/g, ' ')}</td><td>${e.branch}</td><td class="mono-cell">${e.phone || '—'}</td>
      <td>${e.active == 1 ? '<span class="badge b-green">Active</span>' : '<span class="badge b-gray">Inactive</span>'}</td>
      <td><button class="btn btn-outline btn-xs" onclick="ddmsToggleEmployee(${e.id})">${e.active == 1 ? 'Deactivate' : 'Activate'}</button></td></tr>`).join('') :
      '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:20px">No employees yet.</td></tr>'}
    </tbody></table></div></div>`;
}
async function ddmsCreateEmployee() {
  const payload = {
    emp_code: document.getElementById('emp-code').value, name: document.getElementById('emp-name').value,
    designation: document.getElementById('emp-desig').value, branch: document.getElementById('emp-branch').value,
    phone: document.getElementById('emp-phone').value,
  };
  try { await mmApi('ddms_create_employee', payload); showToast('Employee added.', 'success'); renderDDMSEmployees(); }
  catch (e) { showToast(e.message, 'error'); }
}
async function ddmsToggleEmployee(id) {
  try { await mmApi('ddms_toggle_employee', { id }); renderDDMSEmployees(); } catch (e) { showToast(e.message, 'error'); }
}

// ══════════════════════════════════════════════
// ANNEXURE A — PDI CHECKLIST (PDI Technician)
// ══════════════════════════════════════════════
const DDMS_PDI_ITEMS = [
  'Billing and payment / finance / exchange closure complete',
  'Insurance policy active and customer details verified',
  'Form 20 filed; permanent registration number generated and matched',
  'Front and rear HSRP fitted; number and laser codes verified',
  'Invoice, RC acknowledgement and warranty documents ready',
  'No pending hold, approval or open commitment',
  'Battery, engine start, lights, horn and switches checked',
  'Brakes, clutch/throttle, steering and suspension checked',
  'Tyre pressure, wheels and fasteners checked',
  'Fluid levels/leakage and fuel readiness checked',
  'Body panels, paint, decals and seat free of damage',
  'All billed accessories correctly fitted and functioning',
  'Two keys / key code / tool kit handed to delivery bay',
  'Vehicle cleaned; odometer and fuel reading recorded',
];

async function renderDDMSPdi() {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading bookings awaiting PDI…');
  let rows = [];
  try { rows = await mmApi('ddms_get_bookings', { status: 'pdi' }, 'GET'); } catch (e) { showToast(e.message, 'error'); }
  if (!rows.length) { try { rows = await mmApi('ddms_get_bookings', { status: 'insurance' }, 'GET'); } catch (e) {} }
  pc.innerHTML = `<div class="card"><div class="card-hd"><div class="card-title">Bookings Awaiting PDI</div></div>
  <div class="tbl-scroll"><table class="mm-table"><thead><tr><th>Booking No.</th><th>Customer</th><th>Model</th><th>Chassis</th><th>Branch</th><th></th></tr></thead><tbody>
  ${rows.length ? rows.map(b => `<tr><td class="mono-cell">${b.booking_no}</td><td>${b.customer_name}</td><td style="font-size:12px">${b.model || '—'}</td>
    <td class="mono-cell" style="font-size:11px">${b.chassis_no || '—'}</td><td>${b.branch}</td>
    <td><button class="btn btn-blue btn-xs" onclick="renderDDMSPdiForm(${b.id})">Start PDI</button></td></tr>`).join('') :
    '<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">No bookings currently awaiting PDI.</td></tr>'}
  </tbody></table></div></div>`;
}

async function renderDDMSPdiForm(bookingId) {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading PDI checklist…');
  let b;
  try { const all = await mmApi('ddms_get_bookings', {}, 'GET'); b = all.find(x => x.id == bookingId); } catch (e) { showToast(e.message, 'error'); return; }
  if (!b) { showToast('Booking not found.', 'error'); return; }
  pc.innerHTML = `
  <div class="card">
    <div class="card-hd"><div class="card-title">PDI Checklist — ${b.booking_no}</div></div>
    <div class="two-col">
      <table class="mm-table"><tbody>
        <tr><td>Customer Name</td><td>${b.customer_name}</td></tr>
        <tr><td>Contact Number</td><td>${b.customer_phone || '—'}</td></tr>
        <tr><td>Model</td><td>${b.model || '—'}</td></tr>
        <tr><td>Chassis Number</td><td class="mono-cell">${b.chassis_no || '—'}</td></tr>
      </tbody></table>
      <table class="mm-table"><tbody>
        <tr><td>Engine Number</td><td class="mono-cell">${b.engine_no || '—'}</td></tr>
        <tr><td>Outlet</td><td>${b.branch}</td></tr>
        <tr><td>Sales Executive</td><td>${b.sales_executive || '—'}</td></tr>
        <tr><td>CRE Name</td><td>${b.cre || '—'}</td></tr>
      </tbody></table>
    </div>
    <div class="form-row">
      <div class="fg"><label>Planned Delivery Date</label><input type="date" id="pdi-planned-date"></div>
      <div class="fg"><label>Delivery Date</label><input type="date" id="pdi-delivery-date"></div>
    </div>
  </div>
  <div class="card"><div class="card-hd"><div class="card-title">Documentation, Technical, Cosmetic &amp; Accessory PDI</div></div>
    ${DDMS_PDI_ITEMS.map((item, i) => `<label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;text-transform:none;font-size:13px"><input type="checkbox" id="pdi-item-${i}" style="width:auto" data-item="${item}"> ${item}</label>`).join('')}
    <div class="fg"><label>Remarks</label><input id="pdi-remarks" placeholder="Optional remarks or defects noted"></div>
    <div style="display:flex;gap:10px;margin-top:8px">
      <button class="btn btn-green" onclick="ddmsSavePdi(${bookingId},'passed')">✓ Pass PDI</button>
      <button class="btn btn-red" onclick="ddmsSavePdi(${bookingId},'failed')">✗ Fail PDI</button>
    </div>
  </div>`;
}

async function ddmsSavePdi(bookingId, status) {
  const items = DDMS_PDI_ITEMS.map((item, i) => ({ item, ok: document.getElementById('pdi-item-' + i).checked }));
  const payload = {
    booking_id: bookingId, status,
    items_json: JSON.stringify(items),
    remarks: document.getElementById('pdi-remarks').value,
    planned_delivery_date: document.getElementById('pdi-planned-date').value,
    delivery_date: document.getElementById('pdi-delivery-date').value,
  };
  try {
    await mmApi('ddms_save_pdi', payload);
    showToast(status === 'passed' ? 'PDI passed — ready for gatepass.' : 'PDI marked failed.', status === 'passed' ? 'success' : 'error');
    renderDDMSPdi();
  } catch (e) { showToast(e.message, 'error'); }
}

// ══════════════════════════════════════════════
// ANNEXURE D — POST DELIVERY CALL LOG
// D0 (auto) → D+1 & D+15 Quality Calls (MD Office / director)
// → D+25 Service Booking Call (CRE)
// ══════════════════════════════════════════════
async function renderDDMSTelecalling() {
  const pc = document.getElementById('pageContent');
  ddmsLoading(pc, 'Loading post-delivery calls…');
  let rows = [];
  try { rows = await mmApi('ddms_get_telecalling', { status: 'pending' }, 'GET'); } catch (e) { showToast(e.message, 'error'); }
  const isDirector = SESSION.role === 'director';
  const label = isDirector ? 'MD Office Quality Calls (D+1 / D+15)' : 'Service Booking Calls (D+25)';
  pc.innerHTML = `<div class="card"><div class="card-hd"><div class="card-title">${label}</div></div>
  ${rows.length ? rows.map(t => `
    <div style="border:1px solid var(--border2);border-radius:8px;padding:12px 16px;margin-bottom:10px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <div><span class="badge b-blue">${t.follow_up_type}</span> <b>${t.customer_name}</b> — ${t.booking_no} <span style="color:var(--muted);font-size:12px">(${t.model || '—'}, ${t.branch})</span></div>
        <span style="font-size:12px;color:var(--muted)">Due ${t.scheduled_date} | ${t.customer_phone}</span>
      </div>
      ${isDirector ? `
      <div class="form-row-3">
        <div class="fg"><label>Sentiment (1-5)</label><input type="number" min="1" max="5" id="tc-sentiment-${t.id}"></div>
        <div class="fg"><label>Outcome</label><input id="tc-outcome-${t.id}"></div>
        <div class="fg"><label>Next Action</label><input id="tc-next-${t.id}"></div>
      </div>
      <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;text-transform:none;font-size:13px"><input type="checkbox" id="tc-escalate-${t.id}" style="width:auto"> Escalation required</label>
      ` : `
      <div class="form-row">
        <div class="fg"><label>Outcome</label><input id="tc-outcome-${t.id}"></div>
        <div class="fg"><label>Next Action</label><input id="tc-next-${t.id}"></div>
      </div>`}
      <div style="display:flex;gap:8px">
        <button class="btn btn-green btn-sm" onclick="ddmsUpdateFollowup(${t.id},'done')">Mark Done</button>
        <button class="btn btn-outline btn-sm" onclick="ddmsUpdateFollowup(${t.id},'not_reachable')">Not Reachable</button>
      </div>
    </div>`).join('') : '<div class="alert alert-success">No pending calls.</div>'}
  </div>`;
}

async function ddmsUpdateFollowup(id, status) {
  const payload = {
    id, status,
    remarks: status === 'not_reachable' ? 'Customer not reachable' : 'Call completed',
    outcome: document.getElementById('tc-outcome-' + id)?.value || '',
    next_action: document.getElementById('tc-next-' + id)?.value || '',
    sentiment_rating: document.getElementById('tc-sentiment-' + id)?.value || '',
    escalation_required: document.getElementById('tc-escalate-' + id)?.checked ? '1' : '',
  };
  try { await mmApi('ddms_update_followup', payload); showToast('Updated.', 'success'); renderDDMSTelecalling(); }
  catch (e) { showToast(e.message, 'error'); }
}