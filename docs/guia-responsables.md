# Guía para responsables del programa

## Consultar

Entre en la página de **Consulta de dotaciones**. Verá todos los centros, con
filtros encadenados —la isla acota los CEP, y el CEP los municipios— y un
buscador (nombre, código o municipio) sobre lo que quede. Pulse el
nombre de un centro para ver su ficha: el material de la actuación, el modelo,
el lote, el estado y la cantidad. «0» quiere decir que no se le asigna; «Sin
dato», que la hoja no lo indica.

## Sincronizar

Cuando la hoja tenga cambios que deban verse:

1. Abra la pestaña **Sincronización** (también está en el escritorio, en
   Herramientas → Dotaciones).
2. Pulse **Sincronizar dotaciones** y espere: el botón avisa de que está
   trabajando.
3. Lea el resultado:
   - **Correcta**: ya se ven los datos nuevos. Debajo, cuántos centros se
     añadieron, cambiaron o desaparecieron.
   - **Sin cambios**: la hoja es igual que la última vez.
   - **Pendiente de confirmar**: la hoja quitaría muchos centros o alguna
     línea. Mire la lista. Si es correcto, **Confirmar y publicar**; si no
     (una pestaña filtrada, filas borradas por error), **Descartar** y revise
     la hoja.
   - **Error**: no se ha publicado nada y siguen los datos anteriores. El
     mensaje dice por qué: la hoja no está compartida, ha cambiado un rótulo,
     hay un centro repetido…

Los **avisos** (filas sin código, centros sin CEP, líneas canceladas) no
impiden publicar, pero conviene corregirlos en la hoja.

## Si la conexión no funciona

1. Abra en la hoja la pestaña con los datos de las dotaciones.
2. **Archivo → Descargar → Valores separados por comas (.csv)**.
3. En el panel, **Subir un CSV de la hoja → Importar CSV**.

Pasa por las mismas comprobaciones que la sincronización directa.

## Lo que no hace el aplicativo

- No cambia la hoja: los datos se corrigen siempre en la hoja.
- No guarda historial de dotaciones: solo la última versión publicada.
- La conexión con la hoja la configura la administración del sitio.
