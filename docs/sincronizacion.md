# Sincronización

## Qué hace

1. **Candado.** Si otra sincronización está en curso, termina con «En curso».
2. **Lectura.** De Google (pestaña configurada, rango `A1:ZZ3000`, valores sin
   formato) o del CSV subido. Si falla, termina con «Error» y no toca nada.
3. **Validación** (`GridParser`): cabecera «CodCentro», rótulos obligatorios,
   columnas del programa, códigos de ocho cifras, sin centros ni lotes
   repetidos, cantidades enteras no negativas (más de un 5 % ilegibles → se
   para). Avisa de filas omitidas, líneas canceladas y centros sin CEP.
4. **Comparación** con lo publicado por el hash del contenido:
   - igual → «Sin cambios», no se reescribe nada;
   - desaparecen más de 5 centros **y** más del 10 %, o alguna línea → se
     aparta y espera **confirmación**;
   - si no → se **publica** de una vez.
5. **Registro** del resultado, y se suelta el candado pase lo que pase.

Lo publicado **solo** cambia en el paso 4 y solo con una instantánea completa
y válida. Una hoja inaccesible, vacía o con otra forma nunca vacía las
dotaciones.

## Confirmar o descartar

El panel enseña cuántos centros entrarían, cambiarían y desaparecerían, los
veinte primeros que desaparecen y las líneas que se pierden. «Confirmar y
publicar» publica; «Descartar» la olvida. La confirmación caduca a las 24 horas
y se invalida si alguien sincroniza entre medias.

## Configuración (administración)

Herramientas → Dotaciones → «Conexión con la hoja»:

| Campo | Ejemplo |
|---|---|
| Identificador de la hoja | la parte de la URL entre `/d/` y `/edit` |
| Pestaña | el nombre de la pestaña con los datos |
| Programa que se importa | el valor de «Proyecto/Programa de inversión» de las columnas de la actuación |
| Nombre de la actuación en pantalla | `ACT1` |
| Credencial | el JSON de la cuenta de servicio (no se vuelve a mostrar) |

### Crear la cuenta de servicio

1. En un proyecto de Google Cloud de la organización, habilitar la **Google
   Sheets API**.
2. Crear una **cuenta de servicio** sin roles de proyecto y una clave JSON.
3. En la hoja, **Compartir** con la dirección de la cuenta como **Lector**.
4. Pegar el JSON en el campo «Credencial» (o, mejor, en la constante
   `DOT_GOOGLE_SERVICE_ACCOUNT` de `wp-config.php`, si se puede).
5. Comprobar que el servidor llega a `https://oauth2.googleapis.com` y
   `https://sheets.googleapis.com`.

La cuenta tiene solo el ámbito `spreadsheets.readonly`: aunque alguien se
hiciera con la clave, no podría cambiar la hoja.

## Sincronización periódica (no activada)

Se podría añadir un evento diario de WP-Cron que llame a
`Synchronizer::from_google( 0 )`. Usaría el mismo candado y las mismas
comprobaciones; si hiciera falta confirmación, quedaría pendiente para que la
vea quien responde del programa. Se ha dejado fuera a propósito: la hoja se
actualiza en momentos concretos y quien sincroniza ve el resultado.
