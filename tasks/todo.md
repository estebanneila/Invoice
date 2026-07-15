# Todo — IVA recargo de equivalencia / EUR / VERI*FACTU Fase 1

Ver detalle completo en `tasks/plan.md`.

- [x] 1. Flag `equivalence_surcharge` en Customer (migración + modelo + request + resource + frontend)
- [x] 2. EUR por defecto en empresas nuevas (`Company::setupDefaultSettings()`)
- [x] 3. Mapeo IVA→recargo + `EquivalenceSurchargeService` (find-or-create TaxType)
- [x] 4. Exponer el mapeo al frontend vía `/api/v1/config?key=equivalence_surcharge_rates` (+ endpoint resolve-equivalence-surcharge)
- [x] 5. Auto-sugerencia de recargo en frontend (Invoice) — cubre tanto modo `tax_per_item=YES` (CreateItemRowTax.vue) como el modo por defecto `tax_per_item=NO` (CreateTotal.vue)
- [x] 6. Mismo comportamiento en Estimate (componente compartido con Invoice, confirmado)
- [x] Checkpoint 1 — suite Pest completa (270/270 ok) + prueba manual de facturación con y sin recargo
- [x] 7. Tabla y modelo `verifactu_records`
- [x] 8. `VerifactuService` (hash encadenado por empresa)
- [x] 9. `GenerateVerifactuRecordJob` + hooks de disparo + `Bus::chain` con el job de PDF
- [x] 10. QR condicional en el PDF de factura (invoice1/2/3.blade.php)
- [x] 11. Endpoint de exportación de registros VERI*FACTU para auditoría
- [x] Checkpoint 2 (final) — suite completa (270/270) + prueba manual end-to-end en navegador real

## Entorno de prueba local (ya configurado en esta máquina)
- PHP 8.1.34 vía `brew install php@8.1` (proyecto no soporta PHP 8.5 global de esta Mac)
- `composer install` + `composer update simplesoftwareio/simple-qrcode`
- Frontend: `node_modules` reinstalado con `yarn` (no `npm`) para respetar versiones de `yarn.lock` — `npm install` rompía `pinia`/`vue-demi`
- `.env`: `APP_ENV=local`, `DB_CONNECTION=sqlite`, `SESSION_DOMAIN=localhost`, `SANCTUM_STATEFUL_DOMAINS` incluye `localhost:3000,localhost:8000`
- `storage/app/database_created` creado a mano + `settings.profile_complete='COMPLETED'` (se saltea el wizard de instalación al migrar/seedear manualmente en vez de usar el instalador web)

## Bugs encontrados y corregidos durante la prueba manual E2E
1. **`resources/scripts/admin/views/customers/Create.vue`** no tenía el toggle de recargo de equivalencia — solo se había agregado a `CustomerModal.vue`. La vista de página completa (`/admin/customers/create`, usada tanto para crear como editar) es un componente separado. Corregido.
2. **`CreateTotal.vue`** (impuesto a nivel de factura, el modo por defecto de la empresa `tax_per_item=NO`) no tenía la lógica de auto-sugerencia del recargo — solo se había implementado en `CreateItemRowTax.vue` (modo por-ítem). Corregido replicando la misma lógica en `onSelectTax()`.
3. Dos tests de `CustomerTest.php` afirmaban el path JSON incorrecto (`customer.equivalence_surcharge` en vez de `data.equivalence_surcharge`, ya que `CustomerResource` se envuelve por defecto bajo `data`). Corregido.

## Verificado manualmente en navegador (Chrome real, localhost:8000)
- Empresa nueva (seed) quedó en EUR sin especificarlo.
- Cliente "Comercio Minorista SL" creado con recargo activado → `equivalence_surcharge=1` en BD.
- Factura con línea de 1,00€ + IVA 21% → recargo de equivalencia 5.2% (0,05€) agregado automáticamente → total 1,26€.
- Al marcar la factura como enviada: se generó `verifactu_records` (hash SHA-256, `previous_hash` null por ser el primero de la empresa).
- PDF de la factura SENT muestra el código QR; el preview en DRAFT no lo mostraba.
- `GET /api/v1/verifactu-records/export` devuelve el registro completo con hash/payload correctos.
