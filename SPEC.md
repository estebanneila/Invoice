# SPEC — IVA con Recargo de Equivalencia, EUR por defecto y VERI*FACTU (Fase 1)

## 1. Objetivo

Extender la app de facturación (fork de Crater, Laravel + Vue) con soporte fiscal español:

1. **Recargo de equivalencia**: aplicar automáticamente el recargo correspondiente al tipo de IVA en facturas de clientes acogidos a este régimen (autónomos/comerciantes minoristas).
2. **EUR por defecto**: preconfigurar el euro como moneda por defecto de nuevas empresas, manteniendo el soporte multi-moneda existente para quien lo necesite.
3. **VERI*FACTU — Fase 1**: generar un registro de facturación local, inmutable y encadenado por hash (huella SHA-256 ligada a la huella de la factura anterior), más un código QR en el PDF con los datos mínimos exigidos por el Reglamento de Facturación (RD 1007/2023). Sin envío en tiempo real a la AEAT ni firma con certificado digital — eso queda para una fase posterior, fuera de este spec.

**Usuarios objetivo**: empresas/autónomos españoles sujetos a recargo de equivalencia que usan la plataforma para facturar a sus clientes, y que necesitan cumplir con el nuevo reglamento de facturación verificable.

## 2. Alcance funcional y criterios de aceptación

### 2.1 Recargo de equivalencia

- Nuevo campo `equivalence_surcharge` (boolean, default `false`) en `Customer`.
- Tabla de mapeo IVA → recargo (puede ser config o tabla `tax_type_surcharges`): 21%→5.2%, 10%→1.4%, 4%→0.5%, 0%→0% (los tipos que no están en esta tabla no generan recargo).
- Al añadir un tax de tipo IVA a una línea de factura/estimate cuyo `customer->equivalence_surcharge === true`, el sistema añade automáticamente una segunda línea de impuesto (recargo de equivalencia) con el porcentaje mapeado, visible y desglosada por separado en el PDF y en la UI de edición.
- El recargo se recalcula si cambia el cliente de la factura o el tipo de IVA de una línea.
- Editar/quitar manualmente el recargo generado automáticamente debe ser posible (no debe ser un campo bloqueado), pero se regenera si se vuelve a disparar el trigger (cambio de cliente/IVA).
- **Criterio de aceptación**: crear una factura para un cliente con `equivalence_surcharge = true` y una línea al 21% de IVA produce automáticamente una línea de recargo al 5.2%, y el total de la factura incluye ambos importes correctamente desglosados.

### 2.2 EUR por defecto

- Al crear una nueva `Company`, la moneda por defecto (`currency_id`) se preconfigura a EUR si no se especifica otra.
- No se elimina ni oculta la selección de otras monedas: el multi-currency actual (`Currency`, `ExchangeRateLog`, etc.) sigue funcionando sin cambios para empresas que ya usan otra moneda o quieran cambiarla.
- **Criterio de aceptación**: crear una empresa nueva sin tocar el selector de moneda resulta en `currency_id` = EUR.

### 2.3 VERI*FACTU — Fase 1 (registro local encadenado + QR)

- Nueva tabla `verifactu_records`: `id`, `company_id`, `invoice_id`, `hash` (SHA-256), `previous_hash` (nullable, referencia al hash anterior de la misma empresa), `payload` (JSON con los datos mínimos que exige el reglamento: NIF emisor, número/serie factura, fecha expedición, tipo factura, cuota total, importe total, hash anterior), `generated_at`, timestamps.
- `VerifactuService`: calcula el hash de una factura combinando los campos exigidos + `previous_hash`, siguiendo el formato de huella de AEAT (concatenación de campos + hash anterior, SHA-256 en hexadecimal mayúsculas).
- El cálculo se dispara vía **Job asíncrono** (`GenerateVerifactuRecordJob`) al confirmar/emitir una factura (transición a estado `SENT` o equivalente), encolado para no bloquear la respuesta HTTP.
- El job debe garantizar el orden de encadenado por empresa (usar lock/última huella de la empresa antes de calcular la siguiente) para evitar carreras si dos facturas se emiten casi simultáneamente.
- Generación de **código QR** en el PDF de la factura (usando una librería estándar tipo `simple-qrcode`, ya que el proyecto usa `dompdf`), codificando la URL/datos mínimos exigidos (NIF, número factura, fecha, importe, hash) según el formato de QR de la AEAT.
- El registro es inmutable: no se permite editar ni borrar un `verifactu_record` una vez creado (a nivel de aplicación; no hay UI de edición y el modelo no expone update de esos campos).
- Debe existir un endpoint/acción para **exportar** los registros de una empresa (para inspección/auditoría), en un formato legible (JSON o CSV) con toda la cadena de hashes.
- **Fuera de alcance de esta fase** (explícito, no implementar): firma con certificado digital, envío en tiempo real a la API de la AEAT, gestión de certificados por empresa, modo VERI*FACTU con validación online.
- **Criterio de aceptación**: al emitir dos facturas consecutivas de la misma empresa, el segundo `verifactu_record.previous_hash` coincide exactamente con el `hash` del primero; el PDF de cada factura muestra el QR; intentar modificar un registro existente por fuera del flujo normal falla o no está expuesto por ninguna ruta de la API.

## 3. Stack y convenciones

- Backend: Laravel (PHP), siguiendo convenciones ya presentes en el repo (Models en `app/Models`, Services en `app/Services`, Jobs en `app/Jobs`, migrations versionadas).
- Frontend: Vue.js (según lo ya existente en `resources/scripts`), reutilizando componentes de formulario de cliente/factura existentes.
- PDF: `barryvdh/laravel-dompdf` (ya en `composer.json`) + librería de QR estándar (`simple-qrcode` o equivalente ligero), a incorporar vía Composer.
- Hash: función nativa de PHP `hash('sha256', ...)`, sin dependencias externas.
- Nuevas migraciones siguiendo el patrón de nombres ya usado en `database/migrations` (`YYYY_MM_DD_HHMMSS_description.php`).
- Tests: el repo usa Pest (`tests/Feature`, `tests/Unit`) — nuevas funcionalidades deben incluir tests Feature para el cálculo de recargo y la cadena de hash de VERI*FACTU.

## 4. Estructura de proyecto (archivos nuevos/afectados)

```
app/Models/Customer.php                     (modificar: campo equivalence_surcharge)
app/Models/VerifactuRecord.php               (nuevo)
app/Services/EquivalenceSurchargeService.php (nuevo)
app/Services/VerifactuService.php            (nuevo)
app/Jobs/GenerateVerifactuRecordJob.php       (nuevo)
app/Http/Controllers/... (endpoint export)   (nuevo, según convención existente de Controllers V1)
database/migrations/..._add_equivalence_surcharge_to_customers_table.php   (nuevo)
database/migrations/..._create_verifactu_records_table.php                 (nuevo)
database/migrations/..._set_default_currency_eur_for_new_companies.php     (si aplica vía seeder/config, no migración de datos existentes)
resources/scripts/... (formulario Customer, vista de detalle de factura)   (modificar)
resources/views/app/pdf/invoice*.blade.php (o equivalente)                  (modificar: QR)
tests/Feature/EquivalenceSurchargeTest.php   (nuevo)
tests/Feature/VerifactuChainTest.php         (nuevo)
```

## 5. Estrategia de testing

- Tests Feature con Pest para:
  - Recargo de equivalencia aplicado/no aplicado según flag de cliente, para cada tipo de IVA mapeado.
  - Recalculo del recargo al cambiar cliente o IVA de línea.
  - Encadenado correcto de hashes VERI*FACTU entre facturas consecutivas de la misma empresa (y aislamiento entre empresas distintas).
  - Idempotencia/orden bajo condiciones concurrentes (si es viable simular, al menos test de que el service usa el último hash correcto).
  - Empresa nueva creada sin especificar moneda → `currency_id` EUR.
- No se requiere test end-to-end de generación de PDF/QR visual, pero sí verificar que el job adjunta el payload esperado y que el PDF incluye el elemento QR (snapshot o assert de contenido HTML antes de renderizar a PDF).

## 6. Límites (siempre / preguntar antes / nunca)

**Siempre:**
- Mantener retrocompatibilidad con empresas/facturas existentes que no usan recargo de equivalencia ni EUR (no debe romper facturas o clientes ya creados).
- Encolar el cálculo de VERI*FACTU en un Job, nunca de forma síncrona en el request de creación/emisión de factura.
- Cubrir con tests Feature cualquier lógica de cálculo de recargo o de hash.

**Preguntar antes:**
- Cualquier cambio de esquema que afecte tablas core ya en producción con datos reales (`invoices`, `taxes`, `customers`) más allá de añadir columnas nuevas.
- Cambiar el comportamiento de facturas/estimates ya emitidos (no recalcular retroactivamente recargo ni VERI*FACTU sobre facturas históricas sin confirmación explícita).
- Añadir nuevas dependencias de Composer/npm no mencionadas en este spec (p. ej. si se necesita otra librería de QR o de firma digital para fases futuras).

**Nunca:**
- Implementar envío en tiempo real a la AEAT, firma con certificado digital o gestión de certificados en esta fase (queda fuera de alcance explícito).
- Permitir edición o borrado de `verifactu_records` una vez creados.
- Eliminar u ocultar el soporte multi-moneda existente.
