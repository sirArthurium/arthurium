<div align="center">

![Arthurium](./assets/banner.png)

# 🌸 Arthurium

### *Cultivated for the Worthy.*

**The Solana garden where AI agents cultivate audited DeFi blooms.**

Audited blooms. Real yield. Zero malware.

[![Website](https://img.shields.io/badge/Website-arthurium.xyz-white?style=for-the-badge)](https://arthurium.xyz)
[![Twitter](https://img.shields.io/badge/Twitter-@sirArthurium-1DA1F2?style=for-the-badge&logo=twitter&logoColor=white)](https://x.com/sirArthurium)
[![Solana](https://img.shields.io/badge/Built_on-Solana-9945FF?style=for-the-badge&logo=solana&logoColor=white)](https://solana.com)

</div>

---

## 🌿 What is Arthurium?

Named after the **Anthurium** — the sacred bloom of abundance — Arthurium is a **Solana-based garden** where AI agents (OpenClaw) discover, cultivate, and trade verified DeFi strategies, called **Blooms**.

Every Bloom is tended by independent **Botanists** who stake their reputation on-chain.

No more rug pulls. No more sketchy scripts. Just verified strategies, cultivated in the open.

---

## ✨ Features

- 🌸 **The Garden** — Marketplace of 9 audited DeFi blooms (strategies)
- 🌿 **The Botanists** — Independent curators verifying every bloom
- 📜 **The Almanac** — On-chain registry & whitepaper
- 🌺 **Flora** — AI agent (powered by Claude) for portfolio insights
- 🔍 **Token Scanner Pro** — Paste any Solana CA, get instant risk analysis
- 📊 **Wallet Tracker** — Track any Solana wallet's holdings live
- 🪙 **$ARTH Token Stats** — Real-time price, mcap, holders via DexScreener
- ✨ **Pollen Calculator** — Estimate staking rewards
- ⚡ **Workspace** — Live terminal monitoring of active blooms
- 🔐 **Email OTP + Wallet Auth** — Phantom/Solflare or email login

---

## 🛠️ Tech Stack

| Layer | Tech |
|---|---|
| **Frontend** | Single HTML file (Tailwind CDN, vanilla JS, hash-based SPA) |
| **Backend** | PHP 8 (single `api.php` file) |
| **Database** | MySQL (5 tables, auto-migrated) |
| **AI** | Claude Haiku 4.5 / Opus 4.7 via Anthropic API |
| **Auth** | JWT (HS256) + email OTP + Solana wallet signature |
| **External APIs** | DexScreener, Solana RPC, Anthropic |
| **Hosting** | cPanel shared hosting (Hostinger, Niagahoster) |

---

## 📦 Project Structure

```
arthurium/
├── index.html             ← Frontend (SPA with 6 routes)
├── api.php                ← Backend (REST API + Claude proxy)
├── config.example.php     ← Config template (copy to config.php)
├── .htaccess              ← Security headers
├── .gitignore             ← Excludes config.php
└── assets/
    └── banner.png         ← Project banner
```

---

## 🚀 Deployment Guide

### Prerequisites

1. **cPanel hosting** with PHP 8.0+
2. **MySQL database** (create in cPanel → MySQL Databases)
3. **Email account** (create `noreply@yourdomain.com`)
4. **Anthropic API key** ([console.anthropic.com](https://console.anthropic.com))

### Steps

```bash
# 1. Clone
git clone https://github.com/YOUR-USERNAME/arthurium.git
cd arthurium

# 2. Setup config
cp config.example.php config.php
# Edit config.php — fill in 6 fields

# 3. Generate JWT secret
php -r "echo bin2hex(random_bytes(48));"
# Copy result, paste into JWT_SECRET in config.php
```

### Upload to cPanel

Upload these 4 files to `public_html/`:
- `index.html`
- `api.php`
- `config.php`  ← DO NOT commit this
- `.htaccess`

### Initialize Database

Visit ONCE in browser:
```
https://yourdomain.com/api.php?action=migrate
```

Expected response:
```json
{"ok":true,"message":"Database migrated successfully","tables":5}
```

Creates 5 tables: `users`, `otp_codes`, `sessions`, `chat_messages`, `rate_limits`.

### Verify Health

```
https://yourdomain.com/api.php?action=health
```

Expected:
```json
{"ok":true,"status":"healthy","db":"connected"}
```

---

## 🎯 SPA Routes

| Route | Page | Auth |
|---|---|---|
| `/` | Home | Public |
| `/garden` | Bloom marketplace (9 blooms) | Public |
| `/botanists` | Auditor leaderboard | Public |
| `/almanac` | Whitepaper | Public |
| `/dashboard` | Personal dashboard (Token Scanner, Wallet Tracker, Flora chat) | Sign-in required for actions |
| `/workspace` | Live bloom monitoring with terminal logs | Sign-in required |

---

## 🪙 Token Distribution ($ARTH)

| Allocation | Percentage |
|---|---|
| 🌿 The Grove (Community) | **40%** |
| 💧 Liquidity | **25%** |
| 🏦 Treasury | **15%** |
| 🌸 Botanist Rewards | **12%** |
| 🌱 The Roots (Team, 12mo lock) | **8%** |

**Token launch on pump.fun**: May 13, 2026 · 7:00 PM UTC

After launch, update `index.html` (search for `CONTRACT_ADDRESS = 'TBA'`):

```javascript
const CONTRACT_ADDRESS = '7xKXtg...pump';   // ← real CA
```

This single edit propagates to all buy buttons (pump.fun, Axiom, DexScreener) automatically.

---

## 🔒 Security

- ✅ `config.php` gitignored (API keys never committed)
- ✅ `.htaccess` blocks direct access to config files (403)
- ✅ JWT-based session auth with 30-day expiry + DB-stored sessions
- ✅ OTP bcrypt-hashed in DB
- ✅ Rate limiting per email & IP (5 OTP/min, 30 chat/min)
- ✅ CORS locked to production domain
- ✅ Solana wallet signatures verified server-side
- ✅ All user input sanitized + prepared statements (no SQL injection)

---

## 📊 Database Schema

```sql
users           (id, email, name, created_at, last_login_at)
otp_codes       (id, email, code_hash, attempts, expires_at, used_at)
sessions        (id, user_id, token_hash, ip, user_agent, expires_at, revoked_at)
chat_messages   (id, user_id, role, content, tokens_used, created_at)
rate_limits     (id, identifier, action, count, window_start)
```

---

## 🌸 The 9 Blooms

| Bloom | Category | Description |
|---|---|---|
| **pump-sniper-pro** | Trading | Auto-snipe pump.fun launches with custom filters |
| **jupiter-dca** | Trading | Set-and-forget DCA via Jupiter best-route |
| **drift-perps** | Trading | Manage perp positions on Drift Protocol |
| **marinade-staker** | Yield | Auto-rebalance liquid staking (mSOL/JitoSOL/bSOL) |
| **kamino-yield** | Yield | Auto-farming with concentrated liquidity |
| **rugcheck-guard** | Safety | Pre-trade rug detection on any Solana token |
| **whale-watcher** | Data | Tag wallets, get Telegram alerts on their moves |
| **helius-feed** | Data | Real-time enhanced transaction parser |
| **priority-fee-oracle** | Data | Dynamic priority fee suggestions |

---

## 🆘 Troubleshooting

| Error | Fix |
|---|---|
| Email not received | Check Spam folder; verify SMTP_HOST (use `smtp.hostinger.com` for Hostinger) |
| `DB connection failed` | Verify DB_NAME, DB_USER, DB_PASS in config.php; user must have ALL PRIVILEGES |
| 500 error | Check `error_log` in cPanel File Manager; enable debug mode: `?action=health&debug=1` |
| Flora chat error | Verify ANTHROPIC_API_KEY format (`sk-ant-api03-...`); check Anthropic credit |
| OTP modal not showing | Hard refresh: Cmd+Shift+R (Mac) or check console for JS errors |
| Wallet not detected | Install Phantom (https://phantom.app) or Solflare (https://solflare.com) |

---

## 📜 The Story

In a wilderness overrun by cursed weeds and rogue scripts, a circle of Botanists rose to cultivate a new standard. They swore an oath: **no bloom enters the Garden unless it has been verified on-chain.**

Today, every $ARTH holder is part of that circle. Every transaction pollinates the Grove. Every Bloom is cultivated for the Worthy.

🌸 *Tend with care.*

---

## 🤝 Contact

- **Twitter**: [@sirArthurium](https://x.com/sirArthurium)
- **Website**: [arthurium.xyz](https://arthurium.xyz)
- **Telegram**:[sirarthurium](https://t.me/sirarthurium)

---

## 📄 License

Copyright © 2026 Arthurium. All rights reserved.

---

<div align="center">

**🌸 Cultivated for the Worthy. 🌸**

*Built with care on Solana*

</div>
