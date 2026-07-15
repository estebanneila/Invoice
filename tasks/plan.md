# Plan — IVA con Recargo de Equivalencia, EUR por defecto y VERI*FACTU (Fase 1)

## Context

`SPEC.md` (ya escrito en el repo) pide tres cosas sobre el fork de Crater (Laravel + Vue) en `/Users/estebanneila/invoice`: recargo de equivalencia automático para clientes de ese régimen, EUR como moneda por defecto de empresas nuevas, y un registro local encadenado (hash SHA-256) + QR en el PDF como Fase 1 de VERI*FACTU (sin envío a AEAT ni firma digital).

La exploración del código reveló tres restricciones de diseño que no eran obvias desde el spec:

1. **El cálculo de impuestos hoy vive duplicado en el frontend** (`CreateItemRowTax.vue`, `CreateItemRow.vue`) y el backend (`Invoice::createItems/createTaxes`, ídem en `Estimate`) **confía ciegamente** en los montos que manda el cliente — solo aplica `* exchange_rate`. El spec however permite explícitamente editar/quitar el recargo generado, así que la solución correcta **no** es forzar el recargo en el backend en cada guardado (rompería esa flexibilidad), sino replicar el patrón ya existente de "auto-agregar fila de impuesto" en el frontend, y que el backend simplemente provea el `TaxType` del recargo listo para usar (find-or-create), igual que hoy hace con cualquier otro impuesto.
2. **La moneda de empresa no es una columna** de `companies`, es un `CompanySetting` (`Company::setupDefaultSettings()` línea ~220, hoy hardcodeado a id `13`). Hay que resolver el id de EUR por `code`, no hardcodear un número.
3. **Existe ya un endpoint genérico de config** (`GET /api/v1/config?key=X` → `ConfigController` → `config('crater.X')`), usado hoy por `resources/scripts/admin/stores/exchange-rate.js`. Es el lugar natural para exponer la tabla IVA→recargo al frontend sin duplicar la data ni crear un endpoint nuevo.

El plan de abajo está ordenado por dependencias y cortado verticalmente (cada tarea es un camino completo, no una capa).

## Decisiones de diseño (para confirmar, no asumidas del spec)

- **Recargo no es forzado por el backend**: se auto-sugiere en frontend al elegir tax_type IVA en una línea de cliente con `equivalence_surcharge=true`, igual que ya hace `CreateItemRow.vue::updateTax` con las filas en blanco. El backend persiste lo que llega, como con cualquier otro impuesto hoy. Si preferís que el backend fuerce/valide el recargo aunque el spec permite edición manual, avisame antes de implementar la Tarea 4.
- **EUR se resuelve por `code`, no por id fijo**: `Currency::where('code','EUR')->value('id')` con fallback al valor actual (13) si por algún motivo no existe esa fila.
- **Orden de jobs para evitar la carrera del QR**: `GenerateVerifactuRecordJob` y `GenerateInvoicePdfJob` se encadenan con `Bus::chain([...])` en vez de dispatch independientes, para garantizar que el hash exista antes de renderizar el PDF que lo incluye.

## Tareas

### Tarea 1 — Flag `equivalence_surcharge` en Customer (independiente, primero)
**Archivos**: migración nueva (siguiendo `2021_12_21_102521_change_enable_portal_field_of_customers_table.php`), `app/Models/Customer.php` (cast boolean), `app/Http/Requests/CustomerRequest.php` (rule + whitelist en `getCustomerPayload()`), `app/Http/Resources/CustomerResource.php`, `resources/scripts/admin/components/modal-components/CustomerModal.vue` (BaseSwitch, mismo patrón que `enable_portal` línea ~130), `resources/scripts/admin/stub/customer.js`.
**Dependencias**: ninguna.
**Verificación**: test Feature Pest (`tests/Feature/Admin/CustomerTest.php` como referencia de estilo) que crea/actualiza un customer con `equivalence_surcharge=true` y confirma que persiste y se refleja en `CustomerResource`. Manual: abrir el modal de cliente y confirmar que el toggle nuevo aparece y guarda.

### Tarea 2 — EUR por defecto en empresas nuevas (independiente, en paralelo con 1)
**Archivos**: `app/Models/Company.php::setupDefaultSettings()` línea ~220 (reemplazar `?? 13` por lookup de EUR con fallback), opcionalmente una constante en `config/crater.php`.
**Dependencias**: ninguna.
**Verificación**: test Feature que crea una `Company` sin pasar `currency` en el request y confirma `CompanySetting::getSetting('currency', $company->id)` apunta al id cuyo `Currency.code === 'EUR'`. Confirmar que pasar `currency` explícito sigue respetándose (no rompe multi-currency).

### Tarea 3 — Mapeo IVA→recargo + servicio find-or-create de TaxType (bloquea 4, 5, 6)
**Archivos**: array nuevo en `config/crater.php` (p. ej. `equivalence_surcharge_rates => [21 => 5.2, 10 => 1.4, 4 => 0.5, 0 => 0]`), `app/Services/EquivalenceSurchargeService.php` nuevo con un método `resolveSurchargeTaxType(Company $company, float $ivaPercent): ?TaxType` que busca (o crea) el `TaxType` de la empresa con el `percent` mapeado, reusando el patrón de `TaxTypesController::store`/`TaxTypeRequest::getTaxTypePayload()` para el `company_id`/`type=GENERAL`.
**Dependencias**: ninguna (no depende de 1 ni 2, pero 4/5/6 dependen de esta).
**Verificación**: test Unit/Feature que llama al servicio con percent=21 dos veces seguidas para la misma empresa y confirma que la segunda llamada reutiliza el `TaxType` (no duplica filas), y con un percent sin mapeo (ej. 7%) devuelve `null`.

### Tarea 4 — Exponer el mapeo al frontend vía endpoint de config existente
**Archivos**: ninguno nuevo en backend (el array de Tarea 3 en `config/crater.php` ya es servible por `ConfigController` existente sin tocar código). Frontend: helper nuevo (p. ej. `resources/scripts/admin/stores/tax-type.js` o un composable) que hace `axios.get('/api/v1/config?key=equivalence_surcharge_rates')` igual que `exchange-rate.js` líneas 56/225.
**Dependencias**: Tarea 3 (necesita el config key ya definido).
**Verificación**: manual/consola — `GET /api/v1/config?key=equivalence_surcharge_rates` devuelve el mapeo JSON esperado.

### Tarea 5 — Auto-sugerencia de recargo en el frontend (Invoice)
**Archivos**: `resources/scripts/admin/components/estimate-invoice-common/CreateItemRow.vue` (`updateTax` ~400-417, mismo lugar donde ya auto-anexa fila en blanco), `CreateItemRowTax.vue` (`onSelectTax` ~183-190), acceso a `customer.equivalence_surcharge` desde el store de invoice/customer ya cargado en el formulario.
**Lógica**: al seleccionar en una línea un `tax_type` cuyo `percent` está en el mapeo de la Tarea 4, y si el customer de la factura tiene `equivalence_surcharge=true`, auto-agregar una segunda fila de tax con el `tax_type_id` del recargo (resuelto vía Tarea 3 en backend, expuesto por Tarea 4) y el monto calculado con la misma fórmula ya existente (`discountedTotal * percent / 100`).
**Dependencias**: Tarea 1 (flag disponible en customer), Tarea 3 y 4 (mapeo + tax type resuelto).
**Verificación**: manual en navegador (webapp-testing skill) — crear factura para cliente con el flag activo, elegir IVA 21% en una línea, confirmar que aparece automáticamente una línea de recargo al 5.2% y el total la incluye. Confirmar que se puede editar/borrar esa línea manualmente sin que reaparezca hasta el próximo cambio de cliente/IVA.

### Tarea 6 — Mismo comportamiento en Estimate (paralelo a 5)
**Archivos**: componentes equivalentes de estimate si son distintos de los de invoice (confirmar si `CreateItemRow.vue`/`CreateItemRowTax.vue` son compartidos entre invoice/estimate o hay una copia separada — verificar antes de implementar).
**Dependencias**: igual que Tarea 5.
**Verificación**: igual que Tarea 5 pero sobre un estimate.

**Checkpoint 1**: antes de seguir con VERI*FACTU, correr toda la suite de tests Pest existente (`php artisan test` o `./vendor/bin/pest`) para confirmar que nada de lo anterior rompió facturación/estimates existentes, y probar manualmente el flujo completo de creación de factura con y sin recargo.

### Tarea 7 — Tabla y modelo `verifactu_records` (independiente, puede arrancar en paralelo con 1-6)
**Archivos**: migración nueva siguiendo el estilo de `2021_07_09_063502_create_recurring_invoices_table.php` (`$table->id()`, `foreignId('invoice_id')->constrained()->onDelete('cascade')`, `foreignId('company_id')->constrained()`, `string('hash')`, `string('previous_hash')->nullable()`, `json('payload')`, `timestamp('generated_at')`, `timestamps()`), `app/Models/VerifactuRecord.php` nuevo con relaciones `invoice()`/`company()`.
**Dependencias**: ninguna.
**Verificación**: `php artisan migrate` corre sin error; test Feature crea un registro y confirma las relaciones.

### Tarea 8 — `VerifactuService` (cálculo de hash encadenado)
**Archivos**: `app/Services/VerifactuService.php` nuevo. Define el formato exacto de huella (concatenación de: NIF empresa, serie+número factura, fecha expedición, tipo factura, cuota total, importe total, hash anterior) + `hash('sha256', ...)` en mayúsculas hex. Usa `DB::transaction` + `lockForUpdate()` sobre el último `verifactu_records` de la empresa para resolver `previous_hash` sin condiciones de carrera entre facturas concurrentes de la misma empresa.
**Dependencias**: Tarea 7.
**Verificación**: test Feature que emite dos facturas consecutivas de la misma empresa y confirma `record2.previous_hash === record1.hash`; test que confirma que dos empresas distintas tienen cadenas independientes (primer registro de cada una con `previous_hash = null`).

### Tarea 9 — `GenerateVerifactuRecordJob` + hook de disparo + encadenado con el job de PDF
**Archivos**: `app/Jobs/GenerateVerifactuRecordJob.php` nuevo (mismo estilo que `GenerateInvoicePdfJob.php`: `ShouldQueue`, sin `onQueue` explícito). Modificar los puntos de disparo: `app/Http/Controllers/V1/Admin/Invoice/SendInvoiceController.php` (~17-26, después de `$invoice->send()`), `ChangeInvoiceStatusController.php` (~17-35, al pasar a SENT/COMPLETED), y los `dispatch()` de `GenerateInvoicePdfJob` en `InvoicesController.php` (~55, ~90) — reemplazar el dispatch independiente por `Bus::chain([new GenerateVerifactuRecordJob($invoice), new GenerateInvoicePdfJob($invoice)])->dispatch();` para que el hash exista antes de renderizar el PDF.
**Dependencias**: Tarea 8.
**Verificación**: test Feature que envía una factura (`STATUS_SENT`) y confirma que existe un `verifactu_records` asociado tras procesar la cola (`Queue::fake()` + assert dispatched, o ejecutar sync en test env). Manual: enviar una factura real y confirmar en BD que se creó el registro antes de que el PDF cacheado incluya el QR.

### Tarea 10 — QR en el PDF
**Archivos**: agregar librería QR a `composer.json` (`simplesoftwareio/simple-qrcode` o similar), `app/Models/Invoice.php::getPDFData()` (~572-581, agregar `qr_code` al array compartido a la vista **solo si** `$invoice->verifactuRecord` existe), `resources/views/app/pdf/invoice/invoice1.blade.php` (~361-376, `<img>` condicional con el QR en base64).
**Dependencias**: Tarea 9 (necesita el hash ya calculado al momento de renderizar).
**Verificación**: generar PDF de una factura DRAFT (sin verifactu record) → no debe mostrar QR. Generar PDF de una factura SENT (con verifactu record) → debe mostrar QR. Verificar visualmente que el QR decodifica los datos mínimos esperados.

### Tarea 11 — Endpoint de exportación para auditoría (paralelo a 10, depende de 7/8)
**Archivos**: nuevo Controller (p. ej. `app/Http/Controllers/V1/Admin/Verifactu/ExportVerifactuRecordsController.php`) + ruta en `routes/api.php` siguiendo convención de otros export/reportes existentes; formato JSON o CSV con la cadena completa de una empresa.
**Dependencias**: Tarea 7 y 8.
**Verificación**: test Feature que pide el export de una empresa con varios registros y confirma que vienen ordenados y con `previous_hash` consistente.

**Checkpoint 2 (final)**: correr toda la suite de tests, y hacer una prueba manual end-to-end: crear empresa (confirmar EUR), crear cliente con recargo, crear y enviar una factura con IVA 21% (confirmar recargo 5.2% automático, PDF con QR, registro verifactu encadenado), y exportar los registros de la empresa.

## Estrategia de testing (transversal)

Pest, seguir la convención de `tests/Feature/Admin/*Test.php` ya existente. Cada tarea de arriba lista su propio test. No se requiere test end-to-end de renderizado visual del PDF/QR, pero sí assert sobre el HTML/datos compartidos a la vista antes del render a PDF.

## Notas fuera de alcance (confirmadas en el spec, no implementar)

- Firma con certificado digital, envío en tiempo real a la AEAT, gestión de certificados — Fase 2, no tocar en este plan.
- No se toca el soporte multi-currency existente más allá del default de Tarea 2.
