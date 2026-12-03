const express = require('express');
const pino = require('pino');
const qrcode = require('qrcode-terminal');
const {
    default: makeWASocket,
    useMultiFileAuthState,
    DisconnectReason,
    fetchLatestBaileysVersion
} = require('@whiskeysockets/baileys');

const PORT = process.env.WA_BOT_PORT || 3001;
const API_TOKEN = process.env.WA_BOT_TOKEN || '';

const app = express();
app.use(express.json());

let sock = null;
let isConnected = false;

function formatJid(phone) {
    let digits = String(phone || '').replace(/\D/g, '');
    if (!digits) return null;
    if (digits.startsWith('0')) {
        digits = '62' + digits.slice(1);
    }
    return digits + '@s.whatsapp.net';
}

async function startWhatsApp() {
    const { state, saveCreds } = await useMultiFileAuthState('./auth_info');
    const { version } = await fetchLatestBaileysVersion();

    sock = makeWASocket({
        version,
        auth: state,
        logger: pino({ level: 'silent' }),
        printQRInTerminal: false,
        browser: ['PT Technodrives CA Bot', 'Chrome', '1.0.0'],
    });

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            console.log('\n======================================================');
            console.log('SCAN QR CODE WHATSAPP DI BAWAH INI UNTUK MENGAKTIFKAN BOT:');
            console.log('======================================================\n');
            qrcode.generate(qr, { small: true });
        }

        if (connection === 'close') {
            isConnected = false;
            const statusCode = lastDisconnect?.error?.output?.statusCode;
            const shouldReconnect = statusCode !== DisconnectReason.loggedOut;
            console.log('[WA BOT] Koneksi terputus. Reconnect:', shouldReconnect);
            if (shouldReconnect) {
                setTimeout(startWhatsApp, 3000);
            } else {
                console.log('[WA BOT] Sesi logout. Hapus folder wa-bot/auth_info lalu jalankan ulang untuk scan QR baru.');
            }
        } else if (connection === 'open') {
            isConnected = true;
            console.log('\n[WA BOT] Terhubung ke WhatsApp! Siap mengirim notifikasi di port ' + PORT + '\n');
        }
    });
}

app.get('/status', (req, res) => {
    res.json({
        connected: isConnected,
        port: PORT,
    });
});

app.post('/send', async (req, res) => {
    if (API_TOKEN) {
        const authHeader = req.headers.authorization || '';
        const token = req.headers['x-api-token'] || authHeader.replace(/^Bearer\s+/i, '');
        if (token !== API_TOKEN) {
            return res.status(401).json({ status: false, message: 'Unauthorized token' });
        }
    }

    if (!sock || !isConnected) {
        return res.status(503).json({ status: false, message: 'WhatsApp bot belum terhubung (scan QR terlebih dahulu).' });
    }

    const { target, message } = req.body || {};
    const jid = formatJid(target);

    if (!jid || !message) {
        return res.status(400).json({ status: false, message: 'Parameter target dan message wajib diisi.' });
    }

    try {
        const [check] = await sock.onWhatsApp(jid);
        if (!check || !check.exists) {
            console.warn('[WA BOT] Nomor tidak terdaftar di WhatsApp:', jid);
            return res.status(404).json({ status: false, message: 'Nomor tujuan tidak terdaftar di WhatsApp.', target: jid });
        }

        const sent = await sock.sendMessage(check.jid, { text: String(message) });
        console.log('[WA BOT] Pesan terkirim ke', check.jid, 'id:', sent?.key?.id || '-');
        return res.json({ status: true, target: check.jid, messageId: sent?.key?.id || null });
    } catch (err) {
        console.error('[WA BOT] Gagal kirim pesan:', err?.message || err);
        return res.status(500).json({ status: false, message: 'Gagal mengirim pesan WhatsApp.' });
    }
});

app.listen(PORT, '127.0.0.1', () => {
    console.log(`[WA BOT] Server HTTP berjalan di http://127.0.0.1:${PORT}`);
    startWhatsApp();
});
