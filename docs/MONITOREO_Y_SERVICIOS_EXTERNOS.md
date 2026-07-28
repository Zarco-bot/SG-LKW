# Monitoreo y opciones de servicios externos

Preparación al **28/07/2026**. No se contrató, publicó ni vinculó ningún servicio.
Los precios son referencias oficiales en USD, antes de impuestos, y deben
revisarse el día de la compra.

## Monitoreo preparado en la aplicación

| Señal | Uso |
|---|---|
| `/health` | El proceso web responde |
| `/health/ready` | Aplicación y PostgreSQL están disponibles |
| `/health/worker` | El worker procesó su latido dentro del tiempo permitido |
| Logs por `stderr` | Recolección por Docker/proveedor sin archivos locales permanentes |
| Auditoría funcional | Quién cambió usuarios, permisos, proformas y OS |

Configuración inicial recomendada:

- consultar `/health/ready` cada minuto y alertar tras 2–3 fallos;
- consultar `/health/worker` cada 2 minutos;
- heartbeat diario del respaldo y alerta si falta;
- aviso por vencimiento de TLS y dominio;
- alerta por trabajos fallidos de cola y crecimiento anormal de BD;
- guardar logs técnicos sin contraseñas, tokens ni datos sensibles.

[Better Stack](https://betterstack.com/pricing) ofrece un nivel gratuito con 10
monitores/heartbeats y una página de estado. Puede usarse al inicio; el plan con
gestión de incidentes se contrata solo si LKW lo necesita.

## Opción inicial recomendada

Por cercanía regional, simplicidad y costo previsible:

| Componente | Referencia | Estimado |
|---|---|---:|
| App | AWS Lightsail São Paulo, Linux 4 GB / 2 vCPU / 80 GB | USD 24/mes |
| PostgreSQL | Lightsail administrado, 2 GB / 1 core / 80 GB, cifrado | USD 30/mes |
| Copia externa | Cloudflare R2, 100 GB aproximados | USD 1,35/mes |
| DNS + subdominio existente | Cloudflare DNS | USD 0 adicional |
| TLS | Let’s Encrypt | USD 0 |
| Correo transaccional inicial | Resend Free | USD 0 |
| Monitoreo inicial | Better Stack Free | USD 0 |
| **Núcleo estimado** | sin correo empresarial ni impuestos | **USD 55,35/mes** |

Un snapshot del VPS añadiría aproximadamente USD 1–4/mes según el espacio usado.
Lightsail documenta respaldo automático y recuperación a un punto dentro de
7 días para su base administrada; aun así se conserva un dump en otro proveedor.

Fuentes oficiales:
[Lightsail precios](https://aws.amazon.com/lightsail/pricing/),
[regiones Lightsail](https://docs.aws.amazon.com/lightsail/latest/userguide/understanding-regions-and-availability-zones-in-amazon-lightsail.html),
[bases Lightsail](https://docs.aws.amazon.com/lightsail/latest/userguide/amazon-lightsail-choosing-a-database.html),
[FAQ de respaldos](https://docs.aws.amazon.com/lightsail/latest/userguide/amazon-lightsail-faq-databases.html),
[R2](https://developers.cloudflare.com/r2/pricing/),
[Cloudflare DNS](https://developers.cloudflare.com/dns/faq/) y
[Let’s Encrypt](https://letsencrypt.org/about/).

## Alternativa DigitalOcean

- Droplet 4 GB / 2 vCPU: USD 24/mes.
- PostgreSQL administrado 2 GB: USD 30,45/mes.
- Spaces 250 GiB: USD 5/mes.
- Total base aproximado: **USD 59,45/mes**, antes de correo y monitoreo pagados.

Es una alternativa simple, pero DigitalOcean no publica una región sudamericana;
se debe medir la latencia real desde La Paz, Cochabamba y Santa Cruz antes de
decidir.

Fuentes oficiales:
[Droplets](https://www.digitalocean.com/pricing/droplets),
[Managed Databases](https://www.digitalocean.com/pricing/managed-databases),
[Spaces](https://docs.digitalocean.com/products/spaces/details/pricing/) y
[regiones](https://docs.digitalocean.com/platform/regional-availability/).

## Dominio y correos

- Si LKW usa `sistema.lkwbolivia.com`, no necesita comprar otro dominio.
- Si requiere uno nuevo, Cloudflare Registrar indica precio al costo, desde
  aproximadamente USD 7,85/año según extensión:
  [planes](https://www.cloudflare.com/plans/).
- Si las cuentas `@lkwbolivia.com` actuales sirven, el costo incremental es cero.
- Si necesitan proveedor nuevo, Google Workspace Business Starter cuesta
  USD 7/usuario/mes y Standard USD 14/usuario/mes:
  [precios](https://workspace.google.com/pricing?hl=en).
- Para mensajes automáticos del sistema, Resend ofrece 3.000 correos/mes en su
  nivel gratuito; Pro parte de USD 20:
  [precios](https://resend.com/pricing). Postmark parte de USD 15 por 10.000:
  [precios](https://postmarkapp.com/pricing/).

Cuatro buzones nuevos en Workspace Starter añadirían USD 28/mes, llevando la
opción recomendada a unos **USD 83–87/mes** con snapshot.

## Decisiones antes de contratar

LKW debe confirmar:

1. subdominio o dominio nuevo;
2. número de buzones reales;
3. volumen y retención de archivos;
4. volumen de correos automáticos;
5. RPO/RTO y necesidad de alta disponibilidad;
6. presupuesto mensual y responsable de pago;
7. resultado de la medición de latencia desde las tres sucursales.

Se empieza con una app y un worker. El almacenamiento de objetos requiere
instalar y probar el adaptador S3 de Laravel antes de repartir contenedores entre
varios hosts. No se debe contratar alta disponibilidad ni balanceador hasta que
el uso real o un SLA aprobado lo justifiquen.
