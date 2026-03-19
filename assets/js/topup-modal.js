// Top-up modal behavior (moved from dashboard.php)
(function(){
  const RATE = window.TOPUP_RATE || 0;

  // Utility
  function $(sel, ctx){ return (ctx||document).querySelector(sel); }
  function $all(sel, ctx){ return Array.from((ctx||document).querySelectorAll(sel)); }

  // DOM ready
  document.addEventListener('DOMContentLoaded', function() {
    const topUpBtn = $('#topUpBtn');
    const modal = $('#topUpModal');
    const modalBackdrop = $('#topUpBackdrop');
    const modalClose = $('#topUpClose');
    const modalForm = $('#topUpForm');
    const qtyInput = $('#topUpQuantity');
    const phoneInput = $('#topUpPhone');
    const unitPriceEl = $('#topUpUnitPrice');
    const totalCostEl = $('#topUpTotalCost');
    const receiveUnitsEl = $('#topUpReceiveUnits');
    const connectorSelect = $('#connectorSelect');
    const qtySection = $('#topUpQuantitySection');
    const summaryGrid = $('#topUpSummaryGrid');
    const connectorSection = $('#topUpConnectorSection');
    const instructionPanel = $('#topUpInstructionPanel');
    const tanValueEl = $('#topUpTanValue');
    const amountValueEl = $('#topUpAmountValue');
    const expiryCountdownEl = $('#topUpExpiryCountdown');
    const expiryCountdownTopEl = $('#topUpExpiryCountdownTop');
    const statusTextEl = $('#topUpStatusText');
    const copyTanBtn = $('#topUpCopyTan');
    const checkStatusBtn = $('#topUpCheckStatus');
    const backToEditBtn = $('#topUpBackToEdit');

    console && console.log && console.log('TopUp init:', { topUpBtn, modal, modalBackdrop, RATE });

    function openTopUp(){
      if (!modal || !modalBackdrop) return;
      modal.classList.remove('hidden');
      modalBackdrop.classList.remove('hidden');
      try { modal.style.display = 'flex'; modal.style.visibility = 'visible'; } catch(e){}
      try { modalBackdrop.style.display = 'block'; modalBackdrop.style.visibility = 'visible'; } catch(e){}
      if (unitPriceEl) unitPriceEl.textContent = RATE.toFixed(2);
      instructionPanel && instructionPanel.classList.add('hidden');
      qtySection && qtySection.classList.remove('hidden');
      summaryGrid && summaryGrid.classList.remove('hidden');
      connectorSection && connectorSection.classList.remove('hidden');
      updateTopUpEstimates();
    }
    function closeTopUp(){ if (!modal || !modalBackdrop) return; modal.classList.add('hidden'); modalBackdrop.classList.add('hidden'); try { modal.style.display='none'; modal.style.visibility='hidden'; }catch(e){} try{modalBackdrop.style.display='none';modalBackdrop.style.visibility='hidden';}catch(e){} }

    function updateTopUpEstimates(){
      const qty = parseInt(qtyInput?.value || '0', 10) || 0;
      const amount = qty * RATE;
      totalCostEl && (totalCostEl.textContent = amount > 0 ? `MWK ${amount.toFixed(2)}` : '—');
      receiveUnitsEl && (receiveUnitsEl.textContent = `${qty > 0 ? qty : '—'} SMS`);
    }

    if (topUpBtn) topUpBtn.addEventListener('click', function(e){ console && console.log && console.log('topUpBtn clicked', e); openTopUp(); });
    modalClose && modalClose.addEventListener('click', closeTopUp);
    modalBackdrop && modalBackdrop.addEventListener('click', closeTopUp);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeTopUp(); });
    qtyInput && qtyInput.addEventListener('input', updateTopUpEstimates);

    // Toggle instructions
    function initMethodToggles(){ $all('#topUpMethods .method-toggle').forEach(btn=>{ btn.addEventListener('click', function(){ const pm = btn.closest('.payment-method'); const instr = pm && pm.querySelector('.method-instr'); if (!instr) return; instr.classList.toggle('hidden'); btn.textContent = instr.classList.contains('hidden') ? 'How to pay' : 'Hide'; }); }); }
    initMethodToggles();

    // Map operators from API and wire icon selection
    function fetchAndMapPaychanguOperators(){
      fetch('api/paychangu_get_mobile_money.php')
      .then(r=>r.json())
      .then(data=>{
        if (!data.success || !Array.isArray(data.operators)) return;
        const ops = data.operators; const lookup = {};
        ops.forEach(o=>{ const short = (o.short_code||'').toString().toLowerCase(); const ref = (o.ref_id||o.id||o.short_code||'').toString(); const name = (o.name||'').toString().toLowerCase(); if (short) lookup[short]=ref; if (name) lookup[name]=ref; if (name.includes('airtel')) lookup['airtel']=ref; if (name.includes('tnm')||name.includes('mpamba')||name.includes('m-pamba')) lookup['tnm']=ref; });
        $all('#topUpConnectorIcons .connector-icon').forEach(btn=>{ const key = (btn.dataset.connector||'').toString().toLowerCase(); if (lookup[key]) btn.dataset.operatorRef = lookup[key]; else if (lookup[key.replace(/[^a-z0-9]/g,'')]) btn.dataset.operatorRef = lookup[key.replace(/[^a-z0-9]/g,'')]; });
      }).catch(()=>{});
    }
    fetchAndMapPaychanguOperators();

    // Connector icon selection — ensure a clear active state and accessibility attributes
    (function(){
      const icons = $all('#topUpConnectorIcons .connector-icon');
      const hidden = document.getElementById('connectorSelect');
      function clear(){
        icons.forEach(b=>{
          b.classList.remove('ring','ring-2','ring-indigo-400','bg-indigo-50','selected');
          b.setAttribute('aria-pressed','false');
          // remove check badge if present
          const badge = b.querySelector('.connector-selected-badge'); if (badge) badge.remove();
        });
      }
      icons.forEach(b=>{
        // ensure relative positioning so badge can be absolutely positioned
        b.classList.add('relative');
        b.setAttribute('role','button');
        b.setAttribute('tabindex','0');
        b.setAttribute('aria-pressed','false');
        b.addEventListener('click', ()=>{
          clear();
          b.classList.add('ring','ring-2','ring-indigo-400','bg-indigo-50','selected');
          b.setAttribute('aria-pressed','true');
          if (hidden) hidden.value = b.dataset.operatorRef || b.dataset.connector || '';
          const sel = document.getElementById('topUpSelectedOperator');
          if (sel) { sel.textContent = b.title || b.dataset.connector || ''; sel.classList.remove('hidden'); }
          // add a small check badge to indicate active selection
          const badge = document.createElement('span');
          badge.className = 'connector-selected-badge absolute -top-2 -right-2 bg-green-600 text-white rounded-full w-6 h-6 flex items-center justify-center';
          badge.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M16.704 5.04a.75.75 0 010 1.06l-7.25 7.5a.75.75 0 01-1.06 0l-3.25-3.25a.75.75 0 011.06-1.06L9 11.439l6.974-7.212a.75.75 0 011.06 0z" clip-rule="evenodd"/></svg>';
          b.appendChild(badge);
        });
        // support keyboard activation
        b.addEventListener('keydown', (ev)=>{ if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); b.click(); } });
      });
      // If a value is already present in the hidden input (e.g., restoring state), mark corresponding icon
      try{
        const existing = hidden && hidden.value;
        if (existing) {
          const match = icons.find(i => (i.dataset.operatorRef||i.dataset.connector||'') === existing);
          if (match) { match.click(); }
        }
      }catch(e){}
    })();

    // Show top-up success splash overlay
    function showTopUpSplash(resp) {
      if (!resp || !resp.topup_result || !resp.topup_result.success) return;
      const d = resp.topup_result.data || {};
      const voucherAmt = parseFloat(d.voucher_amount || 0);
      const balBefore = parseFloat(d.balance_before || 0);
      const balAfter = parseFloat(d.balance_after || 0);

      // Remove any existing splash
      const old = document.getElementById('topUpSplashOverlay');
      if (old) old.remove();

      const overlay = document.createElement('div');
      overlay.id = 'topUpSplashOverlay';
      overlay.style.cssText = 'position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);animation:fadeIn .3s';
      overlay.innerHTML = '' +
        '<div style="background:#fff;border-radius:16px;padding:32px 28px;max-width:400px;width:90%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.2);animation:scaleIn .3s">' +
          '<div style="width:64px;height:64px;margin:0 auto 16px;background:#10b981;border-radius:50%;display:flex;align-items:center;justify-content:center">' +
            '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="#fff" style="width:36px;height:36px"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>' +
          '</div>' +
          '<h3 style="margin:0 0 4px;font-size:20px;font-weight:700;color:#111827">Account Topped Up Successfully</h3>' +
          '<p style="margin:0 0 20px;font-size:14px;color:#6b7280">' + (resp.topup_result.message || 'Your balance has been updated.') + '</p>' +
          '<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;padding:16px;margin-bottom:20px">' +
            '<div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #d1fae5"><span style="color:#6b7280;font-size:13px">Voucher Amount</span><span style="font-weight:600;color:#111827">MWK ' + voucherAmt.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}) + '</span></div>' +
            '<div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #d1fae5"><span style="color:#6b7280;font-size:13px">Balance Before</span><span style="font-weight:600;color:#111827">MWK ' + balBefore.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}) + '</span></div>' +
            '<div style="display:flex;justify-content:space-between;padding:6px 0"><span style="color:#6b7280;font-size:13px">Balance After</span><span style="font-weight:700;color:#10b981;font-size:16px">MWK ' + balAfter.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}) + '</span></div>' +
          '</div>' +
          '<button id="topUpSplashClose" style="background:#4f46e5;color:#fff;border:none;padding:10px 32px;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;transition:background .2s">OK</button>' +
        '</div>';
      document.body.appendChild(overlay);

      // Add animations
      const style = document.createElement('style');
      style.textContent = '@keyframes fadeIn{from{opacity:0}to{opacity:1}} @keyframes scaleIn{from{opacity:0;transform:scale(.85)}to{opacity:1;transform:scale(1)}}';
      overlay.appendChild(style);

      // Close handlers
      const closeBtn = document.getElementById('topUpSplashClose');
      const closeSplash = function(){ overlay.remove(); };
      if (closeBtn) closeBtn.addEventListener('click', closeSplash);
      overlay.addEventListener('click', function(e){ if (e.target === overlay) closeSplash(); });
    }

    // Show receipt + update balance
    function showReceiptAvailableLocal(ref, resp){
      const btn = document.getElementById('topUpDownloadReceipt'); if (!btn) return; btn.classList.remove('hidden'); btn.onclick = function(){ const url = (resp && resp.receipt) ? resp.receipt : ('api/payment_receipt_pdf.php?reference=' + encodeURIComponent(ref)); window.open(url,'_blank'); };
      if (resp && typeof resp.new_balance !== 'undefined') { const balEl = document.getElementById('smsBalanceValue'); if (balEl) balEl.textContent = Number(resp.new_balance).toLocaleString(); }
      if (checkStatusBtn) checkStatusBtn.disabled = true;
      // Show splash if auto top-up data is present
      showTopUpSplash(resp);
      // Show toast notification for successful top-up
      if (resp && resp.topup_result && resp.topup_result.success) {
        var d = resp.topup_result.data || {};
        var balAfter = parseFloat(d.balance_after || 0);
        window.showToast && window.showToast('success', 'Account Topped Up!', (resp.topup_result.message || 'Your balance has been updated.') + ' New balance: MWK ' + balAfter.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}), 8000);
      } else if (resp && resp.success && !resp.topup_result) {
        window.showToast && window.showToast('success', 'Payment Confirmed', 'Your payment has been confirmed. You can download your receipt.', 6000);
      }
    }

    // Submit handler
    modalForm && modalForm.addEventListener('submit', function(e){
      e.preventDefault(); console && console.log && console.log('topUpForm submit handler fired');
      const qty = parseInt(qtyInput?.value||'0',10)||0; const phone = (phoneInput?.value||'').toString().trim();
      if (!qty || qty<=0) { alert('Please enter a valid SMS quantity.'); return; }
      const selectedOperatorRef = connectorSelect?.value || '';
      if (!selectedOperatorRef) { alert('Please select a payment operator.'); return; }
      const phoneDigits = (phone||'').replace(/\D+/g,''); if (!phoneDigits || phoneDigits.length < 7) { alert('Please enter a valid phone number'); return; }

      const topUpLoader = $('#topUpLoader'); const topUpSubmitBtn = $('#topUpSubmitBtn'); const topUpCancelBtn = $('#topUpCancelBtn');
      if (topUpLoader) topUpLoader.classList.remove('hidden'); const globalSpinner = $('#globalSpinner'); if (globalSpinner) { globalSpinner.classList.remove('hidden'); globalSpinner.setAttribute('aria-hidden','false'); }
      if (topUpSubmitBtn) { topUpSubmitBtn.disabled=true; topUpSubmitBtn.setAttribute('aria-busy','true'); }
      if (topUpCancelBtn) { topUpCancelBtn.disabled=true; topUpCancelBtn.setAttribute('aria-busy','true'); }
      connectorSection && connectorSection.classList.add('hidden');

      const amount = qty * RATE; const env = 'live'; const connector = connectorSelect?.value || ''; const phoneVal = phone;
      const operatorLabel = (document.querySelector('#topUpConnectorIcons .connector-icon.ring')||{}).title || (document.querySelector('#topUpSelectedOperator')?.textContent||'');

      (function(){
        const operatorRef = connectorSelect?.value || '';
        fetch('api/paychangu_initiate_payment.php', {
          method: 'POST', headers: { 'Content-Type':'application/json' },
          body: JSON.stringify({ mobile_money_operator_ref_id: operatorRef, amount: amount, sms_quantity: qty, currency: 'MWK', phone: phoneVal||'', reference_id:'', metadata:{ connector: connector } })
        })
        .then(r=>r.json()).then(data=>({ data })).then(result=>{
          if (!result) return; const { data } = result;
          if (data.success) {
            const ref = data.reference || (data.data && (data.data.charge_id || data.data.ref_id || data.data.ref)) || '';
            const providerData = data.data || {};
            const tan = ref || '';
            const exp = providerData.expired_at || providerData.completed_at || '';
            const expMins = providerData.expiryInMinutes || 15;
            instructionPanel && instructionPanel.classList.remove('hidden');
            if (instructionPanel) { instructionPanel.dataset.reference = ref || ''; instructionPanel.dataset.environment = 'paychangu'; instructionPanel.dataset.qty = String(qty); instructionPanel.dataset.amount = String(amount); }
            qtySection && qtySection.classList.add('hidden'); summaryGrid && summaryGrid.classList.add('hidden'); connectorSection && connectorSection.classList.add('hidden');
            tanValueEl && (tanValueEl.textContent = tan || '—'); amountValueEl && (amountValueEl.textContent = `MWK ${amount.toFixed(2)}`);
            const opValEl = document.getElementById('topUpOperatorValue'); if (opValEl) opValEl.textContent = operatorLabel || (connectorSelect?.value || '');
            document.querySelectorAll('#topUpMethods .method-amount').forEach(el=>{ try{ el.textContent = `MWK ${amount.toFixed(2)}` }catch(e){} });
            const guidance = `Pay MWK ${amount.toFixed(2)} using your preferred bank or mobile money platform and enter TAN: ${tan||'—'} within ${expMins} minutes.`;
            const instructionText = document.getElementById('topUpInstructionText'); instructionText && (instructionText.textContent = guidance);

            let remainingMs = 0;
            if (exp) { const target = new Date(exp).getTime(); const now = Date.now(); remainingMs = Math.max(0, target - now); } else { remainingMs = expMins * 60 * 1000; }
            const updateCountdown = ()=>{ const mins = Math.floor(remainingMs/60000); const secs = Math.floor((remainingMs%60000)/1000); const fmt = `${String(mins).padStart(2,'0')}:${String(secs).padStart(2,'0')}`; if (expiryCountdownEl) expiryCountdownEl.textContent = fmt; if (expiryCountdownTopEl) expiryCountdownTopEl.textContent = 'Expires in: '+fmt; remainingMs = Math.max(0, remainingMs-1000); };
            updateCountdown(); const countdownTimer = setInterval(()=>{ updateCountdown(); if (remainingMs <= 0) clearInterval(countdownTimer); },1000);
            copyTanBtn && (copyTanBtn.onclick = async ()=>{ try{ await navigator.clipboard.writeText(tan||''); alert('TAN copied'); }catch(e){ alert('Copy failed'); } });

            let attempts = 0; const maxAttempts = 20; const intervalMs = 6000;
            const poll = setInterval(()=>{
              attempts++;
              fetch('api/paychangu_check_transaction.php',{ method:'POST', headers:{ 'Content-Type':'application/json' }, body: JSON.stringify({ reference: ref, sms_quantity: qty, amount: amount }) })
              .then(r=>r.json()).then(resp=>{
                if (resp.success){ clearInterval(poll); statusTextEl && (statusTextEl.textContent = 'Payment confirmed. You can download your receipt.'); showReceiptAvailableLocal(ref, resp); }
                else if (attempts >= maxAttempts){ clearInterval(poll); statusTextEl && (statusTextEl.textContent = 'Payment not confirmed yet. You can retry later.'); }
              }).catch(()=>{ if (attempts >= maxAttempts) clearInterval(poll); });
            }, intervalMs);

            checkStatusBtn && (checkStatusBtn.onclick = ()=>{ fetch('api/paychangu_check_transaction.php',{ method:'POST', headers:{ 'Content-Type':'application/json' }, body: JSON.stringify({ reference: ref, sms_quantity: qty, amount: amount }) }).then(r=>r.json()).then(resp=>{ if (resp.success){ statusTextEl && (statusTextEl.textContent = 'Payment confirmed. You can download your receipt.'); showReceiptAvailableLocal(ref, resp); } else { statusTextEl && (statusTextEl.textContent = 'Still awaiting payment confirmation…'); } }).catch(()=>{ statusTextEl && (statusTextEl.textContent = 'Status check failed'); }); });

            backToEditBtn && (backToEditBtn.onclick = ()=>{ instructionPanel && instructionPanel.classList.add('hidden'); qtySection && qtySection.classList.remove('hidden'); summaryGrid && summaryGrid.classList.remove('hidden'); connectorSection && connectorSection.classList.remove('hidden'); });

            if (topUpLoader) topUpLoader.classList.add('hidden'); if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
            if (topUpSubmitBtn) { topUpSubmitBtn.disabled=false; topUpSubmitBtn.removeAttribute('aria-busy'); }
            if (topUpCancelBtn) { topUpCancelBtn.disabled=false; topUpCancelBtn.removeAttribute('aria-busy'); }
          } else {
            if (topUpLoader) topUpLoader.classList.add('hidden'); if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
            if (topUpSubmitBtn) { topUpSubmitBtn.disabled=false; topUpSubmitBtn.removeAttribute('aria-busy'); }
            if (topUpCancelBtn) { topUpCancelBtn.disabled=false; topUpCancelBtn.removeAttribute('aria-busy'); }
            connectorSection && connectorSection.classList.remove('hidden');
            window.showToast ? window.showToast('error', 'Payment Failed', data.message || 'Unknown error', 8000) : alert('Payment initiation failed: ' + (data.message || 'Unknown error'));
          }
        }).catch(err=>{ console.error(err); if (topUpLoader) topUpLoader.classList.add('hidden'); if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); } if (topUpSubmitBtn) { topUpSubmitBtn.disabled=false; topUpSubmitBtn.removeAttribute('aria-busy'); } if (topUpCancelBtn) { topUpCancelBtn.disabled=false; topUpCancelBtn.removeAttribute('aria-busy'); } connectorSection && connectorSection.classList.remove('hidden'); window.showToast ? window.showToast('error', 'Network Error', 'Failed to initiate payment. Please try again.', 8000) : alert('Network error initiating payment.'); });
      })();
    });

    // Backup submit button handler
    const topUpSubmitBtn = document.getElementById('topUpSubmitBtn'); if (topUpSubmitBtn && modalForm) { topUpSubmitBtn.addEventListener('click', function(evt){ try{ evt && evt.preventDefault && evt.preventDefault(); if (typeof modalForm.requestSubmit === 'function') modalForm.requestSubmit(); else modalForm.dispatchEvent(new Event('submit',{ cancelable:true })); }catch(err){ console && console.error && console.error('Submit button backup handler error', err); } }); }
  });

  // Global fallback: if topUp button click isn't bound, intercept click and open modal
  document.addEventListener('click', function(e){ try{ const target = e.target || e.srcElement; if (!target) return; if (target.id === 'topUpBtn' || (target.closest && target.closest('#topUpBtn'))) { const modal = document.getElementById('topUpModal'); const backdrop = document.getElementById('topUpBackdrop'); if (!modal || !backdrop) return; modal.classList.remove('hidden'); backdrop.classList.remove('hidden'); try{ modal.style.display='flex'; modal.style.visibility='visible'; }catch(e){} try{ backdrop.style.display='block'; backdrop.style.visibility='visible'; }catch(e){} if (unitPriceEl) unitPriceEl.textContent = RATE.toFixed(2); const qtyEl = document.getElementById('topUpQuantity'); const totalCostEl = document.getElementById('topUpTotalCost'); const receiveUnitsEl = document.getElementById('topUpReceiveUnits'); const qty = parseInt(qtyEl?.value || '0',10)||0; const amount = qty * RATE; if (totalCostEl) totalCostEl.textContent = amount>0 ? `MWK ${amount.toFixed(2)}`:'—'; if (receiveUnitsEl) receiveUnitsEl.textContent = `${qty>0?qty:'—'} SMS`; } }catch(err){ console && console.error && console.error('Fallback topUp handler error', err); } });

})();
