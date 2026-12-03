# Modelo de datos

Todo vive en opciones del sitio **sin autocarga** (ADR-0007). Nada es
contenido de WordPress: no hay tipos de contenido, ni taxonomías, ni tablas
propias, ni ficheros en `uploads`.

## `dot_snapshot` — lo publicado

```php
array(
    'schema'    => 1,
    'programme' => 'PROG-DEMO',              // el que se configura
    'lines'     => array(
        'L1P1' => array(
            'key'      => 'L1P1',
            'title'    => 'Kit de iniciación',         // «Actuación»
            'status'   => 'Previsto',                      // «Estado»
            'lot'      => 'L1P1',                          // «Lote»
            'device'   => 'Robótica',                      // «Dispositivo»
            'brand'    => '…',                             // «Marca»
            'year'     => '2025',                          // «Año de ejecución»
            'criteria' => '…',                             // «Criterios de reparto»
            'type'     => 'Espacios creativos',            // «Tipo de dotación»
            'group'    => '…',                             // «Agrupamiento»
        ),
        // …una por línea del programa, en el orden de la hoja
    ),
    'centres'   => array(
        '90000001' => array(
            'code'         => '90000001',     // cadena de ocho cifras (ADR-0004)
            'name'         => 'CENTRO ALFA',  // «Denominación completa» (o «Centro»)
            'stage'        => 'TIPO A',       // «DesEtapaCentro»
            'municipality' => '…',
            'island'       => '…',
            'cep'          => '90700001',     // código del «Ámbito de CEP», o ''
            'cep_name'     => 'CEP EJEMPLO NORTE',
            'quantities'   => array( 'L1P1' => 4, 'L1P2' => 0 ), // sin clave = sin dato
        ),
    ),
    'stats'     => array( 'centres' => …, 'lines' => …, 'records' => …, 'allocated' => … ),
    'hash'      => 'sha256 de programme + lines + centres',
    'synced_at' => 1764500000,
    'synced_by' => 12,               // ID de usuario
    'origin'    => 'google' | 'csv' | 'demo',
    'confirmed_by' => 13,            // solo si hubo confirmación
)
```

**Cero y sin dato son distintos**: `0` es «no se le asigna»; la ausencia de la
clave, «la hoja no lo dice».

## `dot_pending_snapshot` — esperando confirmación

`snapshot` (como arriba), `token` (el hash de su contenido), `base_hash` (el de
lo publicado cuando se preparó), `created_at`, `user_id` y `diff` (`added`,
`removed`, `changed`, `added_lines`, `removed_lines`). Caduca a las 24 horas y
se invalida si lo publicado cambia.

## `dot_sync_status` — registro

`last_attempt`, `last_success` e `history` (las diez últimas), cada una con
`at`, `user_id`, `origin`, `result` (`ok`, `unchanged`, `needs_confirmation`,
`confirmed`, `discarded`, `busy`, `error`), `message`, `counts` y `warnings`
(como mucho veinte). Ningún mensaje lleva credenciales ni contenido de la hoja.

## `dot_sync_lock`

`<timestamp>:<token>`. Lo crea `add_option()` y caduca a los cinco minutos.

## `dot_source_settings`

`spreadsheet_id`, `sheet`, `programme`, `label` y `credentials` (JSON con
`client_email`, `private_key` y `private_key_id`). Las constantes
`DOT_GOOGLE_SPREADSHEET_ID` y `DOT_GOOGLE_SERVICE_ACCOUNT` mandan si existen.

## `dot_roster` — listas de altas

Usuario de inicio de sesión o correo => `role` (`dot_mentor` o `dot_cep_adviser`),
`cep` (ocho cifras, o '' para el de su cuenta) y `centres` (los centros
asignados por la tercera lista; si hay alguno, mandan sobre el CEP,
ADR-0017). El texto de cada lista, con sus comentarios, va aparte en
`dot_roster_text`, sin autocarga. Con autocarga: es pequeña y se
consulta en cada visita con sesión (ADR-0016).

## Datos de las personas

| Dato | Dónde | Alcance |
|---|---|---|
| Código de centro | meta de usuario `codigo` (configurable) | Toda la red; lo escribe el inicio de sesión |
| CEP de referencia fijado a mano o por la lista de altas | opción de usuario `dot_cep_code` (`update_user_option`) | Este sitio |
| Perfil que le dio la lista de altas | opción de usuario `dot_roster_role` | Este sitio |
| Aviso tras una sincronización | transitorio `dot_notice_<id>` | Cinco minutos |

No se importa ningún dato de personas de la hoja.
