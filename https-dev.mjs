/**
 * Local HTTPS reverse proxy for PWA testing on a phone over LAN.
 *
 * Usage:
 *   1. Generate trusted certificates (recommended: `mkcert -cert-file .https-dev/cert.pem -key-file .https-dev/key.pem 192.168.x.x localhost`)
 *      and install the mkcert root CA on the phone.
 *   2. Start Laravel: php artisan serve --host=127.0.0.1 --port=8000
 *   3. Run: npm run dev:https
 *   4. Open https://<LAN-IP>:8443/applications on the phone.
 *
 * Environment variables: HTTPS_PORT (default 8443), UPSTREAM_PORT (default 8000),
 * CERT_FILE (default .https-dev/cert.pem), KEY_FILE (default .https-dev/key.pem).
 */
import fs from 'node:fs';
import http from 'node:http';
import https from 'node:https';

const port = Number(process.env.HTTPS_PORT ?? 8443);
const upstreamPort = Number(process.env.UPSTREAM_PORT ?? 8000);
const certFile = process.env.CERT_FILE ?? '.https-dev/cert.pem';
const keyFile = process.env.KEY_FILE ?? '.https-dev/key.pem';

if (!fs.existsSync(certFile) || !fs.existsSync(keyFile)) {
    console.error(`Certificate files not found: ${certFile} and ${keyFile}`);
    console.error('Generate them with mkcert or openssl before running the HTTPS proxy.');
    process.exit(1);
}

const server = https.createServer(
    {
        cert: fs.readFileSync(certFile),
        key: fs.readFileSync(keyFile),
    },
    (request, response) => {
        const hostHeader = request.headers.host ?? `localhost:${port}`;
        const [forwardedHost, explicitPort] = hostHeader.split(':');
        const forwardedPort = explicitPort ?? String(port);
        const remoteAddress = request.socket.remoteAddress ?? '127.0.0.1';
        const priorFor = request.headers['x-forwarded-for'];

        const proxy = http.request(
            {
                hostname: '127.0.0.1',
                port: upstreamPort,
                method: request.method,
                path: request.url,
                headers: {
                    ...request.headers,
                    host: hostHeader,
                    'x-forwarded-proto': 'https',
                    'x-forwarded-port': forwardedPort,
                    'x-forwarded-host': forwardedHost,
                    'x-forwarded-for': priorFor ? `${priorFor}, ${remoteAddress}` : remoteAddress,
                },
            },
            (upstream) => {
                response.writeHead(upstream.statusCode ?? 502, upstream.headers);
                upstream.pipe(response);
            },
        );

        proxy.on('error', (error) => {
            console.error('Upstream request failed:', error.message);
            if (!response.headersSent) {
                response.writeHead(502, { 'Content-Type': 'text/plain; charset=utf-8' });
            }
            response.end('Upstream Laravel server is unavailable.');
        });

        request.pipe(proxy);
    },
);

server.listen(port, '0.0.0.0', () => {
    console.log(`HTTPS proxy listening on https://0.0.0.0:${port} -> http://127.0.0.1:${upstreamPort}`);
    console.log('Keep Laravel running with: php artisan serve --host=127.0.0.1 --port=' + upstreamPort);
});
