import os
import sqlite3
import random
import string
import smtplib
from email.mime.text import MIMEText
from email.mime.multipart import MIMEMultipart
from datetime import datetime, timedelta
from functools import wraps
import requests
from flask import Flask, render_template, request, jsonify, session, redirect, url_for
from werkzeug.security import generate_password_hash, check_password_hash

app = Flask(__name__)
app.secret_key = os.environ.get("SECRET_KEY", "super-secret-change-this-key-2026")

# --- بنیادی سیٹنگز (اب 5sim API Key ایڈمن پینل سے بدلی جا سکے گی) ---
DEFAULT_FIVESIM_API_KEY = os.environ.get("FIVESIM_API_KEY", "YOUR_5SIM_API_KEY_HERE")
FIVESIM_BASE_URL = "https://5sim.net/v1"
DEFAULT_PROFIT_MARGIN = 1.30  # 30% اضافی منافع

# Hostinger SMTP Email Settings (پاسورڈ ری سیٹ ای میل کے لیے)
SMTP_HOST = os.environ.get("SMTP_HOST", "smtp.hostinger.com")
SMTP_PORT = int(os.environ.get("SMTP_PORT", 465))
SMTP_USER = os.environ.get("SMTP_USER", "noreply@yourdomain.com")
SMTP_PASS = os.environ.get("SMTP_PASS", "YOUR_EMAIL_PASSWORD")

# ایڈمن لاگ ان کی معلومات
ADMIN_EMAIL = os.environ.get("ADMIN_EMAIL", "admin@yourdomain.com")
ADMIN_PASSWORD = os.environ.get("ADMIN_PASSWORD", "Admin@1234")

DB_NAME = "panel_database.db"

def get_db():
    conn = sqlite3.connect(DB_NAME)
    conn.row_factory = sqlite3.Row
    return conn

def init_db():
    conn = get_db()
    c = conn.cursor()
    c.execute("""
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            email TEXT UNIQUE,
            password_hash TEXT,
            balance REAL DEFAULT 0.0,
            is_blocked INTEGER DEFAULT 0,
            google_auth INTEGER DEFAULT 0,
            created_at TEXT
        )
    """)
    c.execute("""
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT
        )
    """)
    c.execute("""
        CREATE TABLE IF NOT EXISTS password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT,
            code TEXT,
            expires_at TEXT
        )
    """)
    c.execute("""
        CREATE TABLE IF NOT EXISTS payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            method TEXT,
            sender_number TEXT,
            tid TEXT,
            amount REAL,
            sms_proof TEXT,
            status TEXT DEFAULT 'pending',
            admin_note TEXT,
            created_at TEXT,
            FOREIGN KEY (user_id) REFERENCES users (id)
        )
    """)
    c.execute("""
        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            fivesim_order_id INTEGER,
            country TEXT,
            service TEXT,
            phone TEXT,
            price REAL,
            otp_code TEXT,
            status TEXT,
            created_at TEXT
        )
    """)
    # ڈیفالٹ سیٹنگز محفوظ کریں
    c.execute("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)", ("fivesim_api_key", DEFAULT_FIVESIM_API_KEY))
    c.execute("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)", ("profit_margin", str(DEFAULT_PROFIT_MARGIN)))

    admin = c.execute("SELECT * FROM users WHERE email = ?", (ADMIN_EMAIL,)).fetchone()
    if not admin:
        c.execute(
            "INSERT INTO users (name, email, password_hash, balance, created_at) VALUES (?, ?, ?, ?, ?)",
            ("Admin", ADMIN_EMAIL, generate_password_hash(ADMIN_PASSWORD), 9999.0, datetime.now().isoformat())
        )
    conn.commit()
    conn.close()

init_db()

# ڈیٹا بیس سے لائیو سیٹنگ پڑھنے کا فنکشن
def get_setting(key, default=""):
    conn = get_db()
    row = conn.execute("SELECT value FROM settings WHERE key = ?", (key,)).fetchone()
    conn.close()
    return row["value"] if row and row["value"] else default

def set_setting(key, value):
    conn = get_db()
    conn.execute("INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value", (key, str(value)))
    conn.commit()
    conn.close()

def send_reset_email(to_email, code):
    try:
        msg = MIMEMultipart()
        msg["From"] = SMTP_USER
        msg["To"] = to_email
        msg["Subject"] = "پاسورڈ ری سیٹ کوڈ - Virtual Number Panel"
        body = f"""
        <div style="font-family:sans-serif; padding:20px; background:#0f172a; color:#fff; border-radius:10px;">
            <h2 style="color:#38bdf8;">پاسورڈ ری سیٹ کی درخواست</h2>
            <p>آپ کا 6 ہندسوں کا ویریفیکیشن کوڈ یہ ہے:</p>
            <h1 style="letter-spacing:5px; color:#4ade80;">{code}</h1>
            <p>یہ کوڈ 15 منٹ تک کارآمد ہے۔ اگر آپ نے یہ درخواست نہیں کی تو اس ای میل کو نظر انداز کر دیں۔</p>
        </div>
        """
        msg.attach(MIMEText(body, "html"))
        with smtplib.SMTP_SSL(SMTP_HOST, SMTP_PORT) as server:
            server.login(SMTP_USER, SMTP_PASS)
            server.send_message(msg)
        return True
    except Exception as e:
        print("Email Error:", e)
        return False

def login_required(f):
    @wraps(f)
    def decorated(*args, **kwargs):
        if "user_id" not in session:
            return jsonify({"error": "پہلے لاگ ان کریں"}), 401
        conn = get_db()
        user = conn.execute("SELECT * FROM users WHERE id = ?", (session["user_id"],)).fetchone()
        conn.close()
        if not user or user["is_blocked"] == 1:
            session.clear()
            return jsonify({"error": "آپ کا اکاؤنٹ بلاک کر دیا گیا ہے"}), 403
        return f(*args, **kwargs)
    return decorated

def admin_required(f):
    @wraps(f)
    def decorated(*args, **kwargs):
        if "user_email" not in session or session["user_email"] != ADMIN_EMAIL:
            return jsonify({"error": "صرف ایڈمن رسائی ممکن ہے"}), 403
        return f(*args, **kwargs)
    return decorated

@app.route("/")
def index():
    return render_template("index.html")

@app.route("/admin")
def admin_page():
    if "user_email" not in session or session["user_email"] != ADMIN_EMAIL:
        return redirect(url_for("index"))
    return render_template("admin.html")

@app.route("/api/register", methods=["POST"])
def register():
    data = request.json
    name = data.get("name", "").strip()
    email = data.get("email", "").strip().lower()
    password = data.get("password", "")
    if not email or not password:
        return jsonify({"error": "ای میل اور پاسورڈ ضروری ہے"}), 400
    conn = get_db()
    try:
        conn.execute(
            "INSERT INTO users (name, email, password_hash, balance, created_at) VALUES (?, ?, ?, ?, ?)",
            (name, email, generate_password_hash(password), 0.0, datetime.now().isoformat())
        )
        conn.commit()
        user = conn.execute("SELECT * FROM users WHERE email = ?", (email,)).fetchone()
        session["user_id"] = user["id"]
        session["user_email"] = user["email"]
        return jsonify({"message": "اکاؤنٹ بن گیا!", "user": {"name": user["name"], "email": user["email"], "balance": user["balance"]}})
    except sqlite3.IntegrityError:
        return jsonify({"error": "یہ ای میل پہلے سے رجسٹرڈ ہے"}), 400
    finally:
        conn.close()

@app.route("/api/login", methods=["POST"])
def login():
    data = request.json
    email = data.get("email", "").strip().lower()
    password = data.get("password", "")
    conn = get_db()
    user = conn.execute("SELECT * FROM users WHERE email = ?", (email,)).fetchone()
    conn.close()
    if not user or not check_password_hash(user["password_hash"], password):
        return jsonify({"error": "غلط ای میل یا پاسورڈ"}), 400
    if user["is_blocked"] == 1:
        return jsonify({"error": "آپ کا اکاؤنٹ ایڈمن کی طرف سے بلاک کر دیا گیا ہے"}), 403
    session["user_id"] = user["id"]
    session["user_email"] = user["email"]
    return jsonify({
        "message": "خوش آمدید!",
        "is_admin": user["email"] == ADMIN_EMAIL,
        "user": {"name": user["name"], "email": user["email"], "balance": user["balance"]}
    })

@app.route("/api/google-login", methods=["POST"])
def google_login():
    data = request.json
    email = data.get("email", "").strip().lower()
    name = data.get("name", "Google User")
    if not email:
        return jsonify({"error": "گوگل ڈیٹا نامکمل ہے"}), 400
    conn = get_db()
    user = conn.execute("SELECT * FROM users WHERE email = ?", (email,)).fetchone()
    if not user:
        conn.execute(
            "INSERT INTO users (name, email, password_hash, balance, google_auth, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            (name, email, generate_password_hash("".join(random.choices(string.ascii_letters, k=16))), 0.0, 1, datetime.now().isoformat())
        )
        conn.commit()
        user = conn.execute("SELECT * FROM users WHERE email = ?", (email,)).fetchone()
    conn.close()
    if user["is_blocked"] == 1:
        return jsonify({"error": "آپ کا اکاؤنٹ بلاک ہے"}), 403
    session["user_id"] = user["id"]
    session["user_email"] = user["email"]
    return jsonify({"user": {"name": user["name"], "email": user["email"], "balance": user["balance"]}})

@app.route("/api/logout", methods=["POST"])
def logout():
    session.clear()
    return jsonify({"message": "لاگ آؤٹ ہو گئے"})

@app.route("/api/me")
@login_required
def me():
    conn = get_db()
    user = conn.execute("SELECT id, name, email, balance FROM users WHERE id = ?", (session["user_id"],)).fetchone()
    conn.close()
    return jsonify({"user": dict(user), "is_admin": user["email"] == ADMIN_EMAIL})

@app.route("/api/forgot-password", methods=["POST"])
def forgot_password():
    email = request.json.get("email", "").strip().lower()
    conn = get_db()
    user = conn.execute("SELECT * FROM users WHERE email = ?", (email,)).fetchone()
    if not user:
        conn.close()
        return jsonify({"error": "یہ ای میل رجسٹرڈ نہیں ہے"}), 404
    code = "".join(random.choices(string.digits, k=6))
    expires = (datetime.now() + timedelta(minutes=15)).isoformat()
    conn.execute("INSERT INTO password_resets (email, code, expires_at) VALUES (?, ?, ?)", (email, code, expires))
    conn.commit()
    conn.close()
    if send_reset_email(email, code):
        return jsonify({"message": "6 ہندسوں کا کوڈ آپ کی ای میل پر بھیج دیا گیا ہے!"})
    return jsonify({"error": "ای میل بھیجنے میں مسئلہ آیا (SMTP سیٹنگز چیک کریں)"}), 500

@app.route("/api/reset-password", methods=["POST"])
def reset_password():
    data = request.json
    email = data.get("email", "").strip().lower()
    code = data.get("code", "").strip()
    new_password = data.get("new_password", "")
    conn = get_db()
    row = conn.execute(
        "SELECT * FROM password_resets WHERE email = ? AND code = ? ORDER BY id DESC LIMIT 1",
        (email, code)
    ).fetchone()
    if not row or datetime.fromisoformat(row["expires_at"]) < datetime.now():
        conn.close()
        return jsonify({"error": "غلط یا ایکسپائرڈ کوڈ"}), 400
    conn.execute("UPDATE users SET password_hash = ? WHERE email = ?", (generate_password_hash(new_password), email))
    conn.execute("DELETE FROM password_resets WHERE email = ?", (email,))
    conn.commit()
    conn.close()
    return jsonify({"message": "پاسورڈ کامیابی سے تبدیل ہو گیا! اب لاگ ان کریں۔"})

@app.route("/api/payment/request", methods=["POST"])
@login_required
def payment_request():
    data = request.json
    method = data.get("method")
    sender_number = data.get("sender_number", "").strip()
    tid = data.get("tid", "").strip()
    amount = float(data.get("amount", 0))
    sms_proof = data.get("sms_proof", "").strip()
    if amount <= 0 or not tid or not sender_number:
        return jsonify({"error": "رقم، نمبر اور TID لازمی لکھیں"}), 400
    conn = get_db()
    conn.execute(
        """INSERT INTO payments (user_id, method, sender_number, tid, amount, sms_proof, status, created_at)
           VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)""",
        (session["user_id"], method, sender_number, tid, amount, sms_proof, datetime.now().isoformat())
    )
    conn.commit()
    conn.close()
    return jsonify({"message": "آپ کی پیمنٹ ریکویسٹ ایڈمن کو بھیج دی گئی ہے، ویریفائی ہونے پر بیلنس ایڈ ہو جائے گا۔"})

@app.route("/api/payment/history")
@login_required
def payment_history():
    conn = get_db()
    rows = conn.execute("SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 20", (session["user_id"],)).fetchall()
    conn.close()
    return jsonify({"payments": [dict(r) for r in rows]})

# اب یہ ہر بار ڈیٹا بیس سے تازہ API Key اٹھائے گا
def fivesim_headers():
    api_key = get_setting("fivesim_api_key", DEFAULT_FIVESIM_API_KEY)
    return {"Authorization": f"Bearer {api_key}", "Accept": "application/json"}

@app.route("/api/prices")
def get_prices():
    country = request.args.get("country", "russia")
    profit_margin = float(get_setting("profit_margin", str(DEFAULT_PROFIT_MARGIN)))
    try:
        res = requests.get(f"{FIVESIM_BASE_URL}/guest/prices?country={country}", timeout=10)
        raw = res.json()
        country_data = raw.get(country, {})
        services = []
        for s_name, ops in country_data.items():
            min_cost = None
            total = 0
            for op, info in ops.items():
                cost = float(info.get("cost", 0))
                count = int(info.get("count", 0))
                if count > 0 and (min_cost is None or cost < min_cost):
                    min_cost = cost
                total += count
            if min_cost is not None and total > 0:
                price = round(min_cost * profit_margin, 2)
                if price <= min_cost:
                    price = round(min_cost + 0.02, 2)
                services.append({"service": s_name, "price": price, "count": total})
        return jsonify({"services": services})
    except Exception:
        return jsonify({"error": "ریٹس لوڈ نہیں ہو سکے"}), 500

@app.route("/api/buy", methods=["POST"])
@login_required
def buy_number():
    data = request.json
    country = data.get("country")
    service = data.get("service")
    price = float(data.get("price", 0))
    conn = get_db()
    user = conn.execute("SELECT * FROM users WHERE id = ?", (session["user_id"],)).fetchone()
    if user["balance"] < price:
        conn.close()
        return jsonify({"error": "آپ کا بیلنس کم ہے، پہلے پیمنٹ ایڈ کریں۔"}), 400
    try:
        res = requests.get(f"{FIVESIM_BASE_URL}/user/buy/activation/{country}/any/{service}", headers=fivesim_headers(), timeout=10)
        if res.status_code != 200:
            conn.close()
            return jsonify({"error": "نمبر دستیاب نہیں ہے یا سرور بیلنس/API Key کا مسئلہ ہے۔"}), 400
        order = res.json()
        conn.execute("UPDATE users SET balance = balance - ? WHERE id = ?", (price, user["id"]))
        conn.execute(
            "INSERT INTO orders (user_id, fivesim_order_id, country, service, phone, price, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            (user["id"], order["id"], country, service, order["phone"], price, "PENDING", datetime.now().isoformat())
        )
        conn.commit()
        new_bal = conn.execute("SELECT balance FROM users WHERE id = ?", (user["id"],)).fetchone()["balance"]
        conn.close()
        return jsonify({"id": order["id"], "phone": order["phone"], "balance": round(new_bal, 2)})
    except Exception as e:
        conn.close()
        return jsonify({"error": str(e)}), 500

@app.route("/api/check/<int:order_id>")
@login_required
def check_otp(order_id):
    res = requests.get(f"{FIVESIM_BASE_URL}/user/check/{order_id}", headers=fivesim_headers(), timeout=10)
    if res.status_code == 200:
        data = res.json()
        sms = data.get("sms", [])
        code = sms[0].get("code") if sms else None
        if code:
            conn = get_db()
            conn.execute("UPDATE orders SET otp_code = ?, status = 'COMPLETED' WHERE fivesim_order_id = ?", (code, order_id))
            conn.commit()
            conn.close()
        return jsonify({"code": code, "status": data.get("status")})
    return jsonify({"error": "چیک نہیں ہو سکا"}), 400

@app.route("/api/cancel/<int:order_id>", methods=["POST"])
@login_required
def cancel_order(order_id):
    res = requests.get(f"{FIVESIM_BASE_URL}/user/cancel/{order_id}", headers=fivesim_headers(), timeout=10)
    if res.status_code == 200:
        conn = get_db()
        order = conn.execute("SELECT * FROM orders WHERE fivesim_order_id = ? AND user_id = ?", (order_id, session["user_id"])).fetchone()
        if order and order["status"] == "PENDING":
            conn.execute("UPDATE orders SET status = 'CANCELED' WHERE id = ?", (order["id"],))
            conn.execute("UPDATE users SET balance = balance + ? WHERE id = ?", (order["price"], session["user_id"]))
            conn.commit()
        conn.close()
        return jsonify({"message": "آرڈر کینسل اور رقم واپس ہو گئی"})
    return jsonify({"error": "کینسل نہیں ہو سکا"}), 400

# --- ایڈمن پینل APIs ---
@app.route("/api/admin/data")
@admin_required
def admin_data():
    conn = get_db()
    payments = conn.execute("""
        SELECT p.*, u.email, u.name FROM payments p
        JOIN users u ON p.user_id = u.id
        ORDER BY p.id DESC
    """).fetchall()
    users = conn.execute("SELECT id, name, email, balance, is_blocked, created_at FROM users WHERE email != ?", (ADMIN_EMAIL,)).fetchall()
    conn.close()
    return jsonify({
        "payments": [dict(p) for p in payments],
        "users": [dict(u) for u in users],
        "settings": {
            "fivesim_api_key": get_setting("fivesim_api_key", DEFAULT_FIVESIM_API_KEY),
            "profit_margin": get_setting("profit_margin", str(DEFAULT_PROFIT_MARGIN))
        }
    })

@app.route("/api/admin/settings", methods=["POST"])
@admin_required
def admin_save_settings():
    data = request.json
    api_key = data.get("fivesim_api_key", "").strip()
    profit_margin = data.get("profit_margin", "1.30").strip()
    if not api_key:
        return jsonify({"error": "API Key خالی نہیں ہو سکتی"}), 400
    try:
        pm = float(profit_margin)
        if pm < 1.0:
            return jsonify({"error": "پرافٹ مارجن کم از کم 1.0 ہونا چاہیے (مثلاً 1.30 = 30% منافع)"}), 400
    except ValueError:
        return jsonify({"error": "پرافٹ مارجن درست نمبر میں لکھیں"}), 400
    set_setting("fivesim_api_key", api_key)
    set_setting("profit_margin", str(pm))
    return jsonify({"message": "نئی API Key اور سیٹنگز محفوظ ہو گئیں! اب پوری ویب سائٹ یہی API استعمال کرے گی۔"})

@app.route("/api/admin/payment/<int:pid>/<action>", methods=["POST"])
@admin_required
def admin_payment_action(pid, action):
    note = request.json.get("note", "")
    conn = get_db()
    payment = conn.execute("SELECT * FROM payments WHERE id = ?", (pid,)).fetchone()
    if not payment or payment["status"] != "pending":
        conn.close()
        return jsonify({"error": "یہ پیمنٹ پہلے ہی پروسیس ہو چکی ہے"}), 400
    if action == "approve":
        conn.execute("UPDATE payments SET status = 'approved', admin_note = ? WHERE id = ?", (note or "Approved", pid))
        conn.execute("UPDATE users SET balance = balance + ? WHERE id = ?", (payment["amount"], payment["user_id"]))
    elif action == "reject":
        conn.execute("UPDATE payments SET status = 'rejected', admin_note = ? WHERE id = ?", (note or "Wrong Proof / TID", pid))
    conn.commit()
    conn.close()
    return jsonify({"message": f"پیمنٹ {action} ہو گئی!"})

@app.route("/api/admin/user/<int:uid>/toggle-block", methods=["POST"])
@admin_required
def admin_toggle_block(uid):
    conn = get_db()
    user = conn.execute("SELECT is_blocked FROM users WHERE id = ?", (uid,)).fetchone()
    if user:
        new_status = 0 if user["is_blocked"] == 1 else 1
        conn.execute("UPDATE users SET is_blocked = ? WHERE id = ?", (new_status, uid))
        conn.commit()
    conn.close()
    return jsonify({"message": "یوزر اسٹیٹس اپ ڈیٹ ہو گیا"})

if __name__ == "__main__":
    app.run(debug=False, host="0.0.0.0", port=5000)
