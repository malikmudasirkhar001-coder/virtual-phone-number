<?php
session_start();
if (empty($_SESSION['user_email']) || $_SESSION['user_email'] !== 'admin@yourdomain.com') {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ایڈمن پینل - Shadow OTP 3D</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, sans-serif; }
        body { background: #0f172a; color: #f8fafc; padding: 20px; margin: 0; }
        .container { max-width: 1000px; margin: 0 auto; }
        .card { background: #1e293b; padding: 18px; border-radius: 14px; margin-bottom: 14px; border: 1px solid rgba(255,255,255,0.1); }
        input { width: 100%; padding: 11px; margin: 8px 0 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.15); background: #0f172a; color: #fff; }
        button { padding: 9px 16px; border: none; border-radius: 10px; cursor: pointer; font-weight: bold; margin-left: 6px; }
        .save { background: #2563eb; color: #fff; }
        .approve { background: #10b981; color: #fff; }
        .reject { background: #ef4444; color: #fff; }
        .block { background: #f59e0b; color: #000; }
    </style>
</head>
<body>
<div class="container">
    <h2>⚙️ ایڈمن کنٹرول پینل (<a href="index.php" style="color:#38bdf8; text-decoration:none;">واپس جائیں</a>)</h2>

    <div class="card">
        <h3 style="margin-top:0; color:#38bdf8;">🔑 5sim API Key اور پرافٹ مارجن سیٹنگز</h3>
        <label>5sim API Key:</label>
        <input type="text" id="apiKeyInput" placeholder="اپنی 5sim API Key یہاں پیسٹ کریں">
        <label>پرافٹ مارجن (مثلاً 1.30 = 30% منافع):</label>
        <input type="number" step="0.01" id="marginInput" placeholder="1.30">
        <button class="save" onclick="saveSettings()">💾 سیٹنگز محفوظ کریں</button>
    </div>

    <h3>💰 پیمنٹ ریکویسٹس</h3>
    <div id="paymentsBox"></div>

    <h3>👥 یوزرز لسٹ</h3>
    <div id="usersBox"></div>
</div>

<script>
    async function loadAdmin() {
        const res = await fetch("api.php?action=admin_data");
        const data = await res.json();
        document.getElementById("apiKeyInput").value = data.settings.fivesim_api_key || "";
        document.getElementById("marginInput").value = data.settings.profit_margin || "1.30";

        document.getElementById("paymentsBox").innerHTML = (data.payments || []).map(p => `
            <div class="card">
                <strong>${p.email}</strong> | ${p.method} | <strong>$${p.amount}</strong> | TID: ${p.tid} | نمبر: ${p.sender_number}
                <p style="color:#cbd5e1; font-size:13px;">ثبوت / SMS: ${p.sms_proof}</p>
                <div>اسٹیٹس: <strong>${p.status}</strong></div>
                ${p.status === 'pending' ? `
                    <div style="margin-top:10px;">
                        <button class="approve" onclick="actPayment(${p.id}, 'approve')">✅ Approve (بیلنس ایڈ کریں)</button>
                        <button class="reject" onclick="actPayment(${p.id}, 'reject')">❌ Reject</button>
                    </div>
                ` : ''}
            </div>
        `).join("") || "<p style='color:#94a3b8;'>کوئی پیمنٹ ریکویسٹ نہیں۔</p>";

        document.getElementById("usersBox").innerHTML = (data.users || []).map(u => `
            <div class="card">
                <strong>${u.name}</strong> (${u.email}) | بیلنس: $${Number(u.balance).toFixed(2)} |
                اسٹیٹس: ${u.is_blocked == 1 ? 'بلاک' : 'فعال'}
                <button class="block" onclick="toggleBlock(${u.id})">${u.is_blocked == 1 ? 'ان بلاک کریں' : 'بلاک کریں'}</button>
            </div>
        `).join("") || "<p style='color:#94a3b8;'>ابھی کوئی یوزر رجسٹرڈ نہیں۔</p>";
    }

    async function saveSettings() {
        const res = await fetch("api.php?action=admin_settings", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({
                fivesim_api_key: document.getElementById("apiKeyInput").value,
                profit_margin: document.getElementById("marginInput").value
            })
        });
        const data = await res.json();
        alert(data.message || data.error);
    }

    async function actPayment(pid, act) {
        const note = act === 'reject' ? prompt("وجہ لکھیں (مثلاً Wrong TID):") : "Verified";
        await fetch("api.php?action=admin_payment_action", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ pid, act, note })
        });
        loadAdmin();
    }

    async function toggleBlock(uid) {
        await fetch("api.php?action=admin_toggle_block", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ uid })
        });
        loadAdmin();
    }

    loadAdmin();
</script>
</body>
</html>
