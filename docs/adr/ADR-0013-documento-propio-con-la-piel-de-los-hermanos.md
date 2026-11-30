---
id: ADR-0013
title: "La página del aplicativo es un documento propio con la piel de los hermanos"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0002, ADR-0009]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0013: La página del aplicativo es un documento propio con la piel de los hermanos

## Estado

Propuesta

## Contexto

La primera versión pintaba la consulta dentro del tema del sitio. Quien
mantiene el equipo pidió que se pareciera a los aplicativos hermanos: su
cabecera, el distintivo con el perfil de la cuenta, las pestañas y, en la
vista principal, la forma de **cambiar de usuario para ver el aplicativo como
lo ve cada perfil**.

Los hermanos sirven un documento propio, sin el tema: cabecera con el nombre
del aplicativo y el menú de la cuenta (avatar, nombre y perfil), una barra de
pestañas, el título de la pantalla y un pie, con Bootstrap 5 desde jsDelivr
con SRI. La barra de WordPress se pinta a mano solo para la administración (y
para quien la administración ha suplantado), y ahí está el «Cambiar a…» de
WPFront User Role Editor.

A diferencia de los hermanos, el sitio de destino tiene mucho más contenido
que este aplicativo y su propio Bootstrap 4 en todas las páginas.

## Problema

¿Cómo se consigue la misma apariencia y el mismo cambio de perfil sin tomar el
sitio entero ni chocar con su Bootstrap?

## Decisión

- La página que lleva `[dot_allocations]` —y solo esa, no la portada— se sirve
  en `template_redirect` como un documento propio (`PublicFront\Screen`), con
  la cabecera, el menú de la cuenta, las pestañas, el título y el pie de los
  hermanos. El filtro `dot_standalone_page` a `false` vuelve a pintarla dentro
  del tema.
- **Pestañas** según lo que puede hacer cada persona: la consulta («Mi
  centro», «Centros de mi CEP» o «Todos los centros», según su ámbito más
  amplio), «Sincronización» para quien puede sincronizar y «Ayuda» para todos.
  Cada pestaña es `?dot_tab=`; una pestaña que no le corresponde lleva a la
  primera.
- **Cambiar de perfil**: la barra de WordPress se pinta a mano para la
  administración y para quien la administración suplantó, como en los
  hermanos. En desarrollo trae «DOT: Cambiar a…» con las cuentas de prueba y
  vuelve a la misma vista; en producción, el «Ver como otro usuario» del menú
  de la cuenta lleva a Usuarios, donde WPFront lo ofrece.
- **Bootstrap 5.3.8 y Bootstrap Icons 1.13.2** desde jsDelivr con SRI, con la
  misma versión en `package.json`. Solo los carga este documento, así que no
  conviven con el Bootstrap 4 del sitio.
- La piel es la de los hermanos, con el prefijo `dot-`. El escritorio y el modo
  incrustado, que no cargan Bootstrap, tienen una base mínima en la misma hoja.

## Consecuencias

### Positivas

- Mismo aspecto y misma forma de probar perfiles que el resto de aplicativos.
- El tema del sitio no puede romper la consulta, ni la consulta al tema.

### Negativas

- El menú y el pie del sitio no salen en esa página. Lo que quien despliega
  quiera poner (logotipo, enlaces legales) va por el filtro `dot_chrome`.
- Dos librerías desde un CDN en esa página.

### Neutras

- Sin sesión, la página lleva al inicio de sesión del sitio (CAS en el
  destino) y vuelve.

## Adenda (2026-11-30)

La pestaña «Ayuda» se retira y, con una sola sección, no se pintan pestañas:
ver [ADR-0015](ADR-0015-la-consulta-es-una-tabla-de-centros-por-materiales.md).
