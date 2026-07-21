// ============================================================
// Prueba de carga con k6 - Fase 0 (login + seleccion de sucursal + panel).
//
// Objetivo: 200 usuarios concurrentes en STAGING (requisito no funcional).
//   Local (linea base):  k6 run -e BASE=http://localhost:8080 -e VUS=20  scripts/k6/carga.js
//   Staging (objetivo):  k6 run -e BASE=https://staging... -e VUS=200 -e DUR=3m scripts/k6/carga.js
//
// Usuario de prueba: crear en staging una cuenta dedicada (K6_EMAIL/K6_PASS)
// con contrasena ya cambiada y una sucursal autorizada. NUNCA usar cuentas
// reales de personal. Ver docs/PRUEBAS.md.
// ============================================================
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE || 'http://localhost:8080';
const EMAIL = __ENV.K6_EMAIL || 'carga@lkw.test';
const PASS = __ENV.K6_PASS || 'CargaLocal.2026';
const SUC = __ENV.K6_SUCURSAL || '1';

export const options = {
    vus: Number(__ENV.VUS || 20),
    duration: __ENV.DUR || '1m',
    thresholds: {
        http_req_failed: ['rate<0.01'],           // < 1% de errores
        http_req_duration: ['p(95)<800'],          // p95 < 800 ms
    },
};

function token(html) {
    const m = html.match(/name="_token"\s+value="([^"]+)"/);
    return m ? m[1] : '';
}

export default function () {
    // 1) Formulario de login
    let res = http.get(`${BASE}/login`);
    check(res, { 'login 200': (r) => r.status === 200 });

    // 2) Login
    res = http.post(`${BASE}/login`, { _token: token(res.body), email: EMAIL, password: PASS });
    check(res, { 'login ok': (r) => r.status === 200 || r.status === 302 });

    // 3) Seleccion de sucursal
    res = http.get(`${BASE}/sucursal`);
    http.post(`${BASE}/sucursal`, { _token: token(res.body), sucursal_id: SUC });

    // 4) Panel "Mi trabajo de hoy" (repetido, es el flujo mas frecuente)
    for (let i = 0; i < 3; i++) {
        res = http.get(`${BASE}/home`);
        check(res, { 'home ok': (r) => r.status === 200 });
        sleep(0.5);
    }
}
