<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shadow OTP 3D - ورچوئل نمبر پینل</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, sans-serif; }
        body {
            background: radial-gradient(circle at top left, #1e1b4b, #0f172a 55%, #020617);
            color: #f8fafc; margin: 0; padding: 15px; min-height: 100vh;
        }
        .container { max-width: 1040px; margin: 0 auto; }
        .glass {
            background: rgba(30, 41, 59, 0.58);
            backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 20px; padding: 22px; margin-bottom: 20px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.45), inset 0 1px 0 rgba(255,255,255,0.12);
        }
        .nav { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .brand { font-size: 22px; font-weight: bold; color: #38bdf8; text-shadow: 0 0 15px rgba(56,189,248,0.55); }
        .badge { background: rgba(74, 222, 128, 0.15); color: #4ade80; padding: 7px 15px; border-radius: 30px; font-weight: bold; border: 1px solid rgba(74,222,128,0.35); }
        input, select, textarea, button {
            width: 100%; padding: 12px 14px; margin-top: 8px;
            border-radius: 12px; border: 1px solid rgba(255,255,255,0.15);
            background: rgba(15, 23, 42, 0.85); color: #fff; font-size: 14px; outline: none;
        }
        input:focus, select:focus, textarea:focus { border-color: #38bdf8; }
        button {
            background: linear-gradient(135deg, #0284c7, #2563eb);
            border: none; font-weight: bold; cursor: pointer;
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.35);
            transition: transform 0.15s, box-shadow 0.15s;
        }
        button:hover { transform: translateY(-2px); box-shadow: 0 12px 24px rgba(37, 99, 235, 0.5); }
        .btn-green { background: linear-gradient(135deg, #059669, #10b981); box-shadow: 0 8px 20px rgba(16, 185, 129, 0.3); }
        .btn-red { background: linear-gradient(135deg, #dc2626, #ef4444); box-shadow: 0 8px 20px rgba(239, 68, 68, 0.3); }
        .btn-outline { background: transparent; border: 1px solid #38bdf8; box-shadow: none; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 15px; margin-top: 18px; }
        .card-3d {
            background: rgba(15, 23, 42, 0.78);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 16px; padding: 16px;
            transition: transform 0.2s, border-color 0.2s;
        }
        .card-3d:hover { transform: translateY(-4px); border-color: #38bdf8; }
        .tabs { display: flex; gap: 8px; margin-bottom: 15px; }
        .tabs button { margin-top: 0; }
        .hidden { display: none !important; }
        .otp-code { font-size: 30px; letter-spacing: 6px; color: #4ade80; text-align: center; background: #020617; padding: 15px; border-radius: 12px; margin: 12px 0; border: 1px solid rgba(74,222,128,0.25); }
        .admin-btn { background: rgba(250, 204, 21, 0.15); color: #facc15; padding: 6px 14px; border-radius: 20px; text-decoration: none; font-weight: bold; border: 1px solid rgba(250,204,21,0.3); font-size: 13px; }
    </style>
</head>
<body>
<div class="container">
    <div class="glass nav">
        <div class="brand">⚡ Shadow OTP 3D</div>
        <div id="userBar" class="hidden" style="display:flex; gap:10px; align-items:center;">
            <span class="badge" id="balanceBadge">$0.00</span>
            <a href="admin.php" id="adminLink" class="admin-btn hidden">⚙️ ایڈمن پینل</a>
            <button onclick="logout()" class="btn-red" style="width:auto; margin:0; padding:7px 14px;">لاگ آؤٹ</button>
        </div>
    </div>

    <div id="authSection" class="glass" style="max-width:460px; margin:30px auto;">
        <div class="tabs">
            <button onclick="showAuthTab('login')">لاگ ان</button>
            <button onclick="showAuthTab('register')" class="btn-outline">نیا اکاؤنٹ</button>
            <button onclick="showAuthTab('forgot')" class="btn-outline">پاسورڈ بھول گئے</button>
        </div>
        <div id="loginForm">
            <input type="email" id="loginEmail" placeholder="ای میل لکھیں">
            <input type="password" id="loginPass" placeholder="پاسورڈ لکھیں">
            <button onclick="login()">لاگ ان کریں</button>
        </div>
        <div id="registerForm" class="hidden">
            <input type="text" id="regName" placeholder="آپ کا نام">
            <input type="email" id="regEmail" placeholder="ای میل لکھیں">
            <input type="password" id="regPass" placeholder="مضبوط پاسورڈ لکھیں">
            <button onclick="register()" class="btn-green">اکاؤنٹ بنائیں</button>
        </div>
        <div id="forgotForm" class="hidden">
            <input type="email" id="forgotEmail" placeholder="اپنی رجسٹرڈ ای میل لکھیں">
            <button onclick="sendResetCode()">ای میل پر کوڈ منگوائیں</button>
            <div id="resetStep2" class="hidden" style="margin-top:15px;">
                <input type="text" id="resetCode" placeholder="ای میل والا 6 ہندسوں کا کوڈ">
                <input type="password" id="resetNewPass" placeholder="نیا پاسورڈ لکھیں">
                <button onclick="confirmReset()" class="btn-green">پاسورڈ تبدیل کریں</button>
            </div>
        </div>
    </div>

    <div id="dashboard" class="hidden">
        <div class="tabs">
            <button onclick="showDashTab('numbers')">📱 ورچوئل نمبرز</button>
            <button onclick="showDashTab('wallet')" class="btn-green">💰 بیلنس ایڈ کریں</button>
        </div>

        <div id="activeOrder" class="glass hidden" style="border:1px solid #38bdf8;">
            <h3 style="margin-top:0;">فعال نمبر (Active OTP)</h3>
            <p>نمبر: <strong id="orderPhone" dir="ltr" style="color:#38bdf8; font-size:20px;"></strong></p>
            <div class="otp-code" id="orderOtp">----</div>
            <button onclick="cancelOrder()" class="btn-red">نمبر کینسل کریں (رقم واپس)</button>
        </div>

        <div id="numbersTab" class="glass">
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <select id="countrySelect" onchange="loadPrices()" style="flex:1; min-width:180px;">
                    <option value="russia">روس (Russia)</option>
                    <option value="england">برطانیہ (UK)</option>
                    <option value="usa">امریکہ (USA)</option>
                    <option value="indonesia">انڈونیشیا (Indonesia)</option>
                    <option value="india">انڈیا (India)</option>
                    <option value="philippines">فلپائن (Philippines)</option>
                </select>
                <input type="text" id="searchBox" placeholder="سروس تلاش کریں (whatsapp, tiktok)..." onkeyup="filterServices()" style="flex:1; min-width:180px;">
            </div>
            <div id="servicesGrid" class="grid"></div>
        </div>

        <div id="walletTab" class="glass hidden">
            <h3 style="margin-top:0;">پیمنٹ ایڈ کریں (JazzCash / EasyPaisa / Binance)</h3>
            <p style="color:#cbd5e1; font-size:14px;">پیمنٹ بھیجنے کے بعد نیچے TID اور پورا تصدیقی میسج لکھ کر ریکویسٹ بھیجیں۔ ایڈمن کی تصدیق کے بعد بیلنس شامل ہو جائے گا۔</p>
            <select id="payMethod">
                <option value="JazzCash">JazzCash (Manual Verify)</option>
                <option value="EasyPaisa">EasyPaisa (Manual Verify)</option>
                <option value="Binance">Binance Pay (Manual Verify)</option>
            </select>
            <input type="text" id="paySender" placeholder="بھیجنے والا نمبر یا والٹ آئی ڈی">
            <input type="text" id="payTid" placeholder="ٹرانزیکشن آئی ڈی (TID)">
            <input type="number" step="0.01" id="payAmount" placeholder="رقم (USD میں مثلاً 2.50)">
            <textarea id="paySms" rows="3" placeholder="پورا تصدیقی SMS یا پیمنٹ میسج یہاں پیسٹ کریں"></textarea>
            <button onclick="submitPayment()" class="btn-green">پیمنٹ ریکویسٹ بھیجیں</button>
            <h4 style="margin-top:20px;">پیمنٹ ہسٹری</h4>
            <div id="paymentHistory"></div>
        </div>
    </div>
</div>

<script>
    let allServices = [];
    let activeOrderId = null;
    let otpTimer = null;

    function showAuthTab(tab) {
        ["loginForm","registerForm","forgotForm"].forEach(id => document.getElementById(id).classList.add("hidden"));
        document.getElementById(tab + "Form").classList.remove("hidden");
    }
    function showDashTab(tab) {
        document.getElementById("numbersTab").classList.toggle("hidden", tab !== "numbers");
        document.getElementById("walletTab").classList.toggle("hidden", tab !== "wallet");
        if (tab === "wallet") loadPaymentHistory();
    }
    async function checkSession() {
        const res = await fetch("api.php?action=me");
        if (res.ok) {
            const data = await res.json();
            enterDashboard(data.user, data.is_admin);
        }
    }
    function enterDashboard(user, isAdmin) {
        document.getElementById("authSection").classList.add("hidden");
        document.getElementById("dashboard").classList.remove("hidden");
        document.getElementById("userBar").classList.remove("hidden");
        document.getElementById("balanceBadge").innerText = `$${Number(user.balance).toFixed(2)}`;
        if (isAdmin) document.getElementById("adminLink").classList.remove("hidden");
        loadPrices();
    }
    async function login() {
        const res = await fetch("api.php?action=login", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ email: loginEmail.value, password: loginPass.value })
        });
        const data = await res.json();
        if (!res.ok) return alert(data.error);
        enterDashboard(data.user, data.is_admin);
    }
    async function register() {
        const res = await fetch("api.php?action=register", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ name: regName.value, email: regEmail.value, password: regPass.value })
        });
        const data = await res.json();
        if (!res.ok) return alert(data.error);
        enterDashboard(data.user, false);
    }
    async function sendResetCode() {
        const res = await fetch("api.php?action=forgot_password", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ email: forgotEmail.value })
        });
        const data = await res.json();
        alert(data.message || data.error);
        if (res.ok) document.getElementById("resetStep2").classList.remove("hidden");
    }
    async function confirmReset() {
        const res = await fetch("api.php?action=reset_password", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ email: forgotEmail.value, code: resetCode.value, new_password: resetNewPass.value })
        });
        const data = await res.json();
        alert(data.message || data.error);
        if (res.ok) showAuthTab("login");
    }
    async function logout() {
        await fetch("api.php?action=logout", { method: "POST" });
        location.reload();
    }
    async function loadPrices() {
        const grid = document.getElementById("servicesGrid");
        grid.innerHTML = "<p style='color:#94a3b8;'>ریٹس لوڈ ہو رہے ہیں...</p>";
        const country = document.getElementById("countrySelect").value;
        const res = await fetch(`api.php?action=prices&country=${country}`);
        const data = await res.json();
        allServices = data.services || [];
        renderServices(allServices);
    }
    function renderServices(list) {
        const grid = document.getElementById("servicesGrid");
        if (!list.length) {
            grid.innerHTML = "<p style='color:#94a3b8;'>کوئی سروس نہیں ملی۔</p>";
            return;
        }
        grid.innerHTML = "";
        list.forEach(s => {
            const div = document.createElement("div");
            div.className = "card-3d";
            div.innerHTML = `
                <div style="font-size:17px; font-weight:bold; text-transform:capitalize;">${s.service}</div>
                <div style="display:flex; justify-content:space-between; margin:10px 0; color:#94a3b8; font-size:13px;">
                    <span>تعداد: ${s.count}</span>
                    <span style="color:#4ade80; font-weight:bold;">$${s.price}</span>
                </div>
                <button onclick="buyNumber('${s.service}', ${s.price})">نمبر خریدیں</button>
            `;
            grid.appendChild(div);
        });
    }
    function filterServices() {
        const q = searchBox.value.toLowerCase();
        renderServices(allServices.filter(s => s.service.toLowerCase().includes(q)));
    }
    async function buyNumber(service, price) {
        const res = await fetch("api.php?action=buy", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ country: countrySelect.value, service, price })
        });
        const data = await res.json();
        if (!res.ok) return alert(data.error);
        activeOrderId = data.id;
        orderPhone.innerText = data.phone;
        orderOtp.innerText = "----";
        balanceBadge.innerText = `$${data.balance.toFixed(2)}`;
        document.getElementById("activeOrder").classList.remove("hidden");
        if (otpTimer) clearInterval(otpTimer);
        otpTimer = setInterval(checkOtp, 5000);
    }
    async function checkOtp() {
        if (!activeOrderId) return;
        const res = await fetch(`api.php?action=check&order_id=${activeOrderId}`);
        if (res.ok) {
            const data = await res.json();
            if (data.code) {
                orderOtp.innerText = data.code;
                clearInterval(otpTimer);
            }
        }
    }
    async function cancelOrder() {
        if (!activeOrderId) return;
        const res = await fetch(`api.php?action=cancel&order_id=${activeOrderId}`, { method: "POST" });
        const data = await res.json();
        alert(data.message || data.error);
        clearInterval(otpTimer);
        document.getElementById("activeOrder").classList.add("hidden");
        checkSession();
    }
    async function submitPayment() {
        const res = await fetch("api.php?action=payment_request", {
            method: "POST", headers: {"Content-Type":"application/json"},
            body: JSON.stringify({
                method: payMethod.value,
                sender_number: paySender.value,
                tid: payTid.value,
                amount: payAmount.value,
                sms_proof: paySms.value
            })
        });
        const data = await res.json();
        alert(data.message || data.error);
        loadPaymentHistory();
    }
    async function loadPaymentHistory() {
        const res = await fetch("api.php?action=payment_history");
        const data = await res.json();
        const box = document.getElementById("paymentHistory");
        box.innerHTML = (data.payments || []).map(p => `
            <div class="card-3d" style="margin-top:8px;">
                <strong>${p.method}</strong> - $${p.amount} | TID: ${p.tid} |
                <span style="color:${p.status==='approved'?'#4ade80':p.status==='rejected'?'#f87171':'#facc15'}">${p.status}</span>
                ${p.admin_note ? `<div style="font-size:12px;color:#94a3b8;">نوٹ: ${p.admin_note}</div>` : ''}
            </div>
        `).join("");
    }
    checkSession();
</script>
</body>
</html>
