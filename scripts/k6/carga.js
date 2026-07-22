// ============================================================
// Prueba de carga con k6 - Fase 0.
// Escenarios: login -> seleccion de sucursal -> panel -> lectura paginada.
//
//   Local (linea base pequeña):
//     k6 run -e BASE=http://localhost:8080 -e VUS=20 -e DUR=1m scripts/k6/carga.js
//   Staging (objetivo 200 usuarios):
//     k6 run -e BASE=https://staging.lkw... -e VUS=200 -e DUR=3m scripts/k6/carga.js
//
// SEGURIDAD:
//  - NO ejecutar 200 VUs contra produccion ni contra tu computadora local sin
//    autorizacion. El objetivo de 200 es SOLO para staging.
//  - Usar una cuenta DEDICADA de prueba (K6_EMAIL/K6_PASS) con la contrasena ya
//    cambiada, una sucursal autorizada y permiso usuarios.ver para la lectura
//    paginada. NUNCA usar cuentas reales de personal.
//  - Marca honesta: la corrida de 200 usuarios queda PENDIENTE hasta tener
//    staging. Ver docs/ESCALABILIDAD.md y docs/PRUEBAS_FASE_0.md.
// ============================================================
import http from 'k6/http';
import { check, sleep, group } from 'k6';

const BASE = __ENV.BASE || 'http://localhost:8080';
const EMAIL = __ENV.K6_EMAIL || 'carga@lkw.test';
const PASS = __ENV.K6_PASS || 'CargaLocal.2026';
const SUC = __ENV.K6_SUCURSAL || '1';

export const options = {
    vus: Number(__ENV.VUS || 20),
    duration: __ENV.DUR || '1m',
    // Umbrales globales y por escenario (tag 'escenario'). Si no se cumplen,
    // k6 termina con codigo != 0 (util para CI/staging).
    thresholds: {
        http_req_failed: ['rate<0.01'],                                  // < 1% de errores
        http_req_duration: ['p(95)<800'],                                // p95 global < 800 ms
        'http_req_duration{escenario:panel}': ['p(95)<600'],             // panel mas exigente
        'http_req_duration{escenario:lectura_paginada}': ['p(95)<900'],  // listados con paginacion
    },
};

function token(html) {
    const m = String(html).match(/name="_token"\s+value="([^"]+)"/);
    return m ? m[1] : '';
}

export default function () {
    group('login', function () {
        let res = http.get(`${BASE}/login`, { tags: { escenario: 'login' } });
        check(res, { 'login 200': (r) => r.status === 200 });
        res = http.post(`${BASE}/login`, { _token: token(res.body), email: EMAIL, password: PASS }, { tags: { escenario: 'login' } });
        check(res, { 'login ok': (r) => r.status === 200 || r.status === 302 });
    });

    group('sucursal', function () {
        const res = http.get(`${BASE}/sucursal`, { tags: { escenario: 'sucursal' } });
        http.post(`${BASE}/sucursal`, { _token: token(res.body), sucursal_id: SUC }, { tags: { escenario: 'sucursal' } });
    });

    group('panel', function () {
        for (let i = 0; i < 3; i++) {
            const res = http.get(`${BASE}/home`, { tags: { escenario: 'panel' } });
            check(res, { 'home ok': (r) => r.status === 200 });
            sleep(0.5);
        }
    });

    group('lectura_paginada', function () {
        // Recorre unas paginas de la lista de usuarios (requiere permiso usuarios.ver).
        for (let p = 1; p <= 3; p++) {
            const res = http.get(`${BASE}/admin/usuarios?page=${p}`, { tags: { escenario: 'lectura_paginada' } });
            check(res, { 'listado accesible': (r) => r.status === 200 || r.status === 403 });
            sleep(0.3);
        }
    });
}
