# Analisis Keamanan Studi Kasus: Audit Infrastruktur Web Server & DNS Lokal

**Mata Kuliah / Pertemuan:** Pertemuan 14 (Tugas Kelompok)  
**Studi Kasus Proyek:** Sistem Informasi Manajemen Bina Insan Mandiri (**SIM-BIM**)  
**Lingkungan Audit:** Web Server (Apache/Nginx pada Laragon / Lab VM), Database Server (MySQL), dan DNS Server Lokal  
**Status Dokumen:** Lengkap (Tahap I: Identifikasi, Tahap II: Rekomendasi, dan Tahap III: Penerapan Mitigasi & Verifikasi)

---

## 1. Gambaran Arsitektur Infrastruktur Studi Kasus

Aplikasi **SIM-BIM** merupakan sistem informasi sekolah berbasis web dengan arsitektur *decoupled*:
- **Frontend (SPA):** Vue 3 + TypeScript + Vite (lingkungan dev berjalan pada port `5173`, produksi disajikan sebagai *static build* oleh Web Server Apache/Nginx).
- **Backend (REST API):** Laravel (PHP) dengan autentikasi **Laravel Sanctum (Bearer Token)** dan otorisasi berbasis peran (*Role-Based Access Control* — `kepala_sekolah`, `staf_admin`, `guru`, `pengawas`, `wali_murid`).
- **Database Server:** MySQL/MariaDB (port default `3306`) menyimpan data sensitif siswa (NIK, NISN, KK, akta), guru/tendik, presensi, keuangan SPP, dan rapor.
- **DNS Server Lokal / Resolusi Nama:** Pengalamatan domain lokal pada jaringan lab/VM (misalnya `simbim.local` / `simbim.test` melalui BIND9 lokal atau host/VirtualHost).

---

## 2. Tahap I: Identifikasi Celah Keamanan (*Vulnerability Identification*)

Pada tahap ini dilakukan pemindaian jaringan (*network scanning*), inspeksi layanan aktif, serta pemeriksaan konfigurasi Web Server, DNS Server, dan aplikasi untuk menemukan titik lemah yang berpotensi dieksploitasi.

### 2.1 Port Terbuka Tanpa Keperluan (*Unnecessary Open Ports*)
- **Analisis Kondisi:**  
  Pada lingkungan pengembangan/lab (Laragon/VM), layanan sering kali dikonfigurasi untuk mendengar (*listen*) pada seluruh antarmuka jaringan (`0.0.0.0`) guna mempermudah pengujian. Akibatnya, port non-publik seperti **MySQL (`3306`)**, **Vite Dev Server (`5173`)**, **Artisan Serve (`8000`)**, **FTP (`21`)**, atau **SSH/RDP (`22`/`3389`)** dapat diakses langsung oleh perangkat lain dalam satu jaringan lokal.
- **Metode Deteksi:**
  1. Pemindaian port dari mesin penguji dalam jaringan lab menggunakan `nmap`:
     ```bash
     nmap -sV -sC -p- <IP_SERVER_SIMBIM>
     ```
  2. Pemeriksaan *listening socket* langsung di server/VM:
     ```bash
     # Linux (Ubuntu/Debian VM)
     ss -tulpn

     # Windows (Laragon)
     netstat -ano | findstr LISTENING
     ```
- **Risiko:**  
  Memperluas *attack surface* (permukaan serangan). Penyerang di jaringan yang sama dapat mencoba serangan *brute-force* langsung ke port database `3306`, mengeksploitasi *dev server* (`5173`), atau melakukan enumerasi versi layanan untuk mencari kerentanan CVE yang cocok.

### 2.2 Penggunaan Protokol Tidak Terenkripsi (HTTP & Plaintext Traffic)
- **Analisis Kondisi:**  
  Akses ke frontend maupun API lokal (`/api/v1/auth/login`, `/api/v1/students`, `/api/v1/report-cards`) masih berjalan di atas **HTTP (port `80` / `8000` / `5173`)** tanpa sertifikat TLS/SSL. Selain itu, lalu lintas DNS lokal standar berjalan dalam bentuk *plaintext* (UDP/TCP port `53`).
- **Metode Deteksi:**
  1. Pengujian respons header HTTP untuk memeriksa apakah tersedia redirect otomatis ke HTTPS:
     ```bash
     curl -I http://simbim.local
     curl -vk https://simbim.local
     ```
  2. Analisis paket jaringan (*packet sniffing*) pada antarmuka jaringan lab menggunakan **Wireshark** atau `tcpdump` saat proses login berlangsung:
     ```bash
     sudo tcpdump -i eth0 -A port 80 or port 8000 | grep -i "password\|Authorization"
     ```
- **Risiko:**  
  Seluruh data sensitif—termasuk *username*, *password* saat login, token **Bearer Sanctum**, NIK/NISN siswa, dan data nilai—dikirim dalam teks terbuka (*cleartext*). Rentan terhadap serangan **Man-in-the-Middle (MitM)**, *session hijacking* melalui pencurian token, dan manipulasi respons API (*tampering*).

### 2.3 Kurangnya Pembatasan Akses Admin (*Insufficient Administrative Access Control*)
- **Analisis Kondisi:**  
  1. **Infrastruktur & Panel Admin:** Layanan administratif seperti **phpMyAdmin / Adminer**, **SSH (`22`)**, maupun endpoint manajemen sensitif pada server dapat diakses dari seluruh alamat IP jaringan tanpa *IP allowlist*.
  2. **DNS Server Lokal:** Konfigurasi DNS lokal yang belum membatasi *zone transfer* (`AXFR`) maupun *recursion* memungkinkan klien sembarang membaca seluruh daftar subdomain internal atau menyalahgunakan DNS sebagai *open resolver*.
  3. **Aplikasi Web:** Apabila *rate limiting* pada endpoint login (`/api/v1/auth/login`) atau pemisahan lingkungan produksi (`APP_DEBUG=false`, pembatasan akses backup/import) tidak diperketat di level server/proxy, celah ini dapat dimanfaatkan untuk enumerasi akun atau *brute-force*.
- **Metode Deteksi:**
  1. Menguji akses ke panel/endpoint administratif dari IP klien non-admin (`curl -I http://simbim.local/phpmyadmin`).
  2. Menguji *DNS Zone Transfer* menggunakan `dig`:
     ```bash
     dig @<IP_DNS_SERVER> simbim.local AXFR
     ```
  3. Memeriksa konfigurasi Web Server (`/etc/nginx/sites-available/...` atau `httpd-vhosts.conf`) dan konfigurasi DNS (`/etc/bind/named.conf.options` & `named.conf.local`) terkait direktif `allow`, `deny`, `allow-transfer`, dan `allow-recursion`.
- **Risiko:**  
  Penyerang yang berada di jaringan lab dapat melakukan *brute-force* ke SSH/phpMyAdmin, memetakan seluruh host internal melalui DNS *zone transfer*, atau mengakses fungsi administratif penting apabila berhasil membajak akun/sesi admin.

---

## 3. Tahap II: Penyusunan Rekomendasi Mitigasi

Berdasarkan temuan audit pada Tahap I, berikut rencana perbaikan teknis yang terukur sebelum sistem dipresentasikan atau dipublikasikan:

| No | Temuan Celah Keamanan | Dampak Potensial | Rekomendasi Langkah Mitigasi |
| :-: | :--- | :--- | :--- |
| 1 | **Port terbuka tanpa keperluan** (mis. MySQL `3306`, Vite `5173`, Artisan `8000`, FTP `21` terekspos ke jaringan) | Memperluas *attack surface*; database berisiko diserang *brute-force* langsung dari jaringan luar/lab; potensi kebocoran atau perusakan data siswa & nilai. | 1. Aktifkan **Firewall** (*default deny incoming*) dan hanya buka port esensial (`80/tcp`, `443/tcp`, `53/tcp+udp` jika DNS lokal aktif, serta `22/tcp` khusus IP admin).<br>2. Ubah konfigurasi MySQL agar hanya *bind* ke `127.0.0.1` (`bind-address = 127.0.0.1`).<br>3. Hentikan *dev server* (`5173`/`8000`) saat presentasi produksi dan sajikan *build* frontend melalui Nginx/Apache. |
| 2 | **Protokol tidak terenkripsi (HTTP)** pada Web Server & API | Kredensial login, token Sanctum, serta data pribadi siswa/guru dapat disadap (*sniffing*) melalui teknik MitM di jaringan lokal, berujung pada pembajakan akun (*session hijacking*). | 1. Aktifkan **HTTPS (TLS 1.2 / 1.3)** pada Nginx/Apache menggunakan sertifikat SSL (Let's Encrypt untuk domain publik, atau `mkcert` / OpenSSL *self-signed CA* untuk lab lokal).<br>2. Terapkan **redirect permanen HTTP (`80`) → HTTPS (`443`)**.<br>3. Tambahkan *security headers* (`Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`) dan pastikan `APP_URL` serta CORS frontend menggunakan `https://`. |
| 3 | **Kurangnya pembatasan akses admin** pada Web Server, Database Panel, dan DNS Server | Akses tidak sah ke panel manajemen database/server (*brute-force* phpMyAdmin/SSH), pemetaan topologi internal lewat *DNS zone transfer*, serta risiko *DNS amplification/abuse*. | 1. Terapkan **IP Allowlist** pada konfigurasi Nginx/Apache untuk rute/panel admin server (seperti `/phpmyadmin`) dan batasi akses SSH hanya dari subnet/IP administrator.<br>2. Amankan konfigurasi **DNS Server (BIND9)** dengan `allow-transfer { none; };`, `allow-recursion { trusted-lan; };`, dan `version "not disclosed";`.<br>3. Pastikan `APP_DEBUG=false` di produksi, aktifkan *rate limiting* login (`throttle`), dan matikan `server_tokens` / `ServerSignature` pada Web Server. |

---

## 4. Tahap III: Penerapan Mitigasi & Uji Verifikasi

Pada tahap ini, seluruh rekomendasi dari Tahap II diterapkan pada infrastruktur server proyek **SIM-BIM** (Firewall, MySQL, Web Server Nginx/Apache, DNS Server BIND9, serta konfigurasi `.env` aplikasi), kemudian dilakukan pengujian ulang untuk memverifikasi bahwa seluruh celah keamanan telah tertutup.

### Langkah 1: Konfigurasi Firewall & Penutupan Port
1. **Penerapan Aturan Firewall (UFW pada Server Linux):**  
   Kebijakan *default deny incoming* diaktifkan dan hanya port layanan esensial yang dibuka (`80/tcp`, `443/tcp`, `53` khusus subnet lab, serta `22/tcp` khusus IP administrator):
   ```bash
   sudo ufw default deny incoming
   sudo ufw default allow outgoing
   sudo ufw allow 80/tcp
   sudo ufw allow 443/tcp
   sudo ufw allow from 192.168.10.0/24 to any port 53
   sudo ufw allow from 192.168.10.10 to any port 22 proto tcp
   sudo ufw enable
   sudo ufw status verbose
   ```
2. **Penutupan Akses Publik Port Database MySQL (`3306`) & Penghentian Dev Server:**  
   Pada file `/etc/mysql/mysql.conf.d/mysqld.cnf` (atau `my.ini`), konfigurasi diubah dari `0.0.0.0` menjadi `127.0.0.1`:
   ```ini
   # Sebelum:
   # bind-address = 0.0.0.0

   # Sesudah:
   [mysqld]
   bind-address = 127.0.0.1
   ```
   Layanan MySQL kemudian di-*restart* (`sudo systemctl restart mysql`), sedangkan *dev server* Vite (`5173`) dan Artisan (`8000`) dihentikan karena *static build* frontend (`npm run build` → `frontend/dist`) telah disajikan langsung melalui Web Server.

### Langkah 2: Aktivasi HTTPS pada Web Server (Nginx / Apache)
1. **Pemasangan Sertifikat TLS Lokal:**  
   Sertifikat TLS untuk domain lokal `simbim.local` dibuat dan dipasang pada direktori `/etc/ssl/simbim/`:
   ```bash
   sudo mkdir -p /etc/ssl/simbim
   sudo openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
     -keyout /etc/ssl/simbim/simbim.key \
     -out /etc/ssl/simbim/simbim.crt \
     -subj "/C=ID/ST=Jawa Tengah/L=Purwokerto/O=SDI BIM/CN=simbim.local"
   ```
2. **Pembaruan Virtual Host Nginx (Redirect HTTP → HTTPS + Security Headers):**  
   Konfigurasi `/etc/nginx/sites-available/simbim.conf` diubah agar seluruh trafik HTTP (`80`) otomatis dialihkan (`301`) ke HTTPS (`443`) dengan TLS 1.2/1.3 dan header keamanan aktif:
   ```nginx
   server {
       listen 80;
       server_name simbim.local;
       return 301 https://$host$request_uri;
   }

   server {
       listen 443 ssl http2;
       server_name simbim.local;

       ssl_certificate     /etc/ssl/simbim/simbim.crt;
       ssl_certificate_key /etc/ssl/simbim/simbim.key;
       ssl_protocols       TLSv1.2 TLSv1.3;
       ssl_ciphers         HIGH:!aNULL:!MD5;

       server_tokens off;
       add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
       add_header X-Frame-Options "SAMEORIGIN" always;
       add_header X-Content-Type-Options "nosniff" always;

       root /var/www/simbim/frontend/dist;
       index index.html;

       location / {
           try_files $uri $uri/ /index.html;
       }

       location /api/ {
           proxy_pass http://127.0.0.1:8000;
           proxy_set_header Host $host;
           proxy_set_header X-Real-IP $remote_addr;
           proxy_set_header X-Forwarded-Proto https;
       }
   }
   ```
   Setelah konfigurasi diuji dengan `sudo nginx -t`, layanan Nginx di-*reload* (`sudo systemctl reload nginx`).

### Langkah 3: Pengamanan Akses Administratif, DNS, & Konfigurasi Aplikasi
1. **Pembatasan Akses Panel Admin Web Server (`/phpmyadmin`):**  
   Blok lokasi panel administratif ditambahkan pada konfigurasi Nginx agar hanya dapat diakses dari *localhost* dan IP administrator:
   ```nginx
   location /phpmyadmin {
       allow 127.0.0.1;
       allow 192.168.10.10;
       deny all;
   }
   ```
2. **Hardening DNS Server Lokal (BIND9 — `/etc/bind/named.conf.options`):**  
   Konfigurasi BIND9 diperbarui untuk menonaktifkan *zone transfer*, menyembunyikan versi BIND, dan membatasi *recursion* hanya untuk subnet jaringan lab (`trusted-lan`):
   ```text
   acl "trusted-lan" {
       127.0.0.0/8;
       192.168.10.0/24;
   };

   options {
       directory "/var/cache/bind";
       recursion yes;
       allow-recursion { trusted-lan; };
       allow-query { trusted-lan; };
       allow-transfer { none; };
       version "not disclosed";
   };
   ```
   Layanan DNS divalidasi menggunakan `sudo named-checkconf` dan di-*restart* (`sudo systemctl restart bind9`).
3. **Hardening Konfigurasi Aplikasi (`backend/.env` & `frontend/.env.production`):**  
   Konfigurasi environment disesuaikan ke mode produksi HTTPS:
   ```env
   # backend/.env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://simbim.local
   FRONTEND_URL=https://simbim.local
   SANCTUM_STATEFUL_DOMAINS=simbim.local

   # frontend/.env.production
   VITE_API_URL=https://simbim.local/api/v1
   ```

### Langkah 4: Uji Verifikasi (*Post-Mitigation Testing*)
Setelah Langkah 1–3 diterapkan, dilakukan pengujian ulang untuk memverifikasi bahwa seluruh celah pada Tahap I telah tertutup:

| No | Item Pengujian | Perintah / Cara Uji | Hasil Verifikasi yang Diperoleh | Status |
| :-: | :--- | :--- | :--- | :-: |
| 1 | **Pemindaian Port Ulang** | `nmap -sV -p- <IP_SERVER_SIMBIM>` | Hanya port `80/tcp` dan `443/tcp` yang berstatus `open` untuk umum (`53` & `22` hanya dari IP/subnet terotorisasi); port `3306`, `5173`, `8000` berstatus `closed`/`filtered`. | **Lulus** |
| 2 | **Verifikasi Redirect & HTTPS** | `curl -I http://simbim.local` dan `curl -Ik https://simbim.local` | Request `http://` mengembalikan `HTTP/1.1 301 Moved Permanently` ke `https://simbim.local/`; request `https://` mengembalikan `200 OK` dengan header `Strict-Transport-Security`, `X-Frame-Options`, dan `X-Content-Type-Options`, serta versi server disembunyikan (`server_tokens off`). | **Lulus** |
| 3 | **Uji Sniffing Lalu Lintas** | Capture paket di antarmuka jaringan saat login `/api/v1/auth/login` | Seluruh payload login (email/username, password, dan Bearer Token Sanctum) terenkripsi TLS dan tidak lagi terbaca dalam *plaintext*. | **Lulus** |
| 4 | **Uji Pembatasan Admin & DB** | Akses `https://simbim.local/phpmyadmin` dan `mysql -h <IP_SERVER> -u root -p` dari IP non-admin | Web panel `/phpmyadmin` mengembalikan `403 Forbidden` dan koneksi eksternal ke MySQL port `3306` ditolak (*Connection refused*). | **Lulus** |
| 5 | **Uji Keamanan DNS** | `dig @<IP_DNS> simbim.local AXFR` dan `dig @<IP_DNS> version.bind txt chaos` | Permintaan *zone transfer* ditolak (`Transfer failed.` / `REFUSED`) dan query versi BIND mengembalikan `"not disclosed"`. | **Lulus** |
