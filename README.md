# SASERCO

Management system for a cooperative secretary.

> **Demo version.** All people, organisations' records and accounts in this repository are fictional. Production keys, uploads and logs are not included. The interface is mainly in Bahasa Melayu.

## Overview

The system brings a cooperative secretary's work into one place: member records, annual shares and dividends, meetings, minutes, official letters, receipts and documents. Members' personal data is encrypted, but staff can still search it.

## Features

- Member records with Excel import and yearly share and dividend history
- Meetings with agendas, notices, QR attendance and minutes
- Official letters and minutes, for print or Word
- Receipts, forms and document preview (DOCX, PPTX, PDF)
- AES-256-GCM encryption with HMAC blind indexes for searching
- Mandatory TOTP login, known devices, attempt limits and a hash-chained audit log

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8, no framework |
| Database | MySQL / MariaDB, schema created automatically |
| Encryption | OpenSSL AES-256-GCM, HMAC-SHA256 |
| Frontend | HTML, CSS, JavaScript, SheetJS, docx-preview |

## Project structure

```
teamsucoop.site/   web root
  inc/             database, encryption, security, documents
  assets/          CSS, JavaScript, fonts, sample letterhead
  simpanan/        encrypted files (empty)
saserco-rahsia.zzlocal.php   local configuration template
```

## Run locally (Windows + XAMPP)

The setup scripts use fixed local paths, so clone into this exact folder:

```bash
git clone <repository-url> C:\xampp\htdocs\zz_saserco
```

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Run `zz_setup.bat`. It creates the `zz_saserco` database, new local keys and fictional members.
3. Open <http://localhost/zz_saserco/teamsucoop.site/>.

## Demo accounts

These work only on your local copy.

| Role | Login | Password |
|---|---|---|
| Admin | `admin_demo` | `Demo-Koperasi-2027!` |
| Viewer | `pemerhati_demo` | `Demo-Koperasi-2027!` |

For the second step, add the setup key `JBSWY3DPEHPK3PXP` to an authenticator app. It is a public demo key.

## Author

Muhammad Taufiq bin Rosdan
