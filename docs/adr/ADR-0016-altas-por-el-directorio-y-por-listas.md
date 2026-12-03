---
id: ADR-0016
title: "Las direcciones reciben su perfil del directorio corporativo; mentorías y asesorías, de dos listas"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0009, ADR-0010, ADR-0014]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-fable-5-2"
---

# ADR-0016: Las direcciones reciben su perfil del directorio corporativo; mentorías y asesorías, de dos listas

## Estado

Propuesta

## Contexto

- El aplicativo decide qué ve cada persona por sus capacidades y por dos datos
  de su cuenta: el código de centro y el CEP de referencia (ADR-0010). No
  decía cómo llega cada persona a tener su perfil: quedaba «a mano en
  Usuarios» (PLAN-0001, fase 5).
- Los equipos directivos son varios cientos: a mano no es viable. El
  directorio corporativo sí sabe quién lo es y de qué centro, y otro subsitio
  de la misma red ya lo consulta al iniciar sesión con un snippet propio.
- Ningún sistema dice quién es mentoría o asesoría (ADR-0010). Son decenas de
  personas, cambian cada curso, y muchas no tienen todavía cuenta en el sitio:
  el inicio de sesión corporativo la crea la primera vez que entran.

## Problema

¿Cómo recibe cada persona su perfil sin dar de alta una a una?

## Alternativas consideradas

### Opción 1: todo a mano en Usuarios

Inviable para las direcciones, y para mentorías y asesorías obliga a esperar a
que cada una haya entrado alguna vez.

### Opción 2: un formulario que da de alta de golpe a las cuentas que ya existen

No sirve para quien todavía no ha entrado nunca, y retirar un perfil vuelve a
ser a mano.

### Opción 3: el directorio para las direcciones y dos listas que se aplican al entrar

## Decisión

Opción 3.

- **Equipos directivos**: un snippet de despliegue, fuera de este repositorio
  porque nombra el directorio y el sitio, consulta el directorio corporativo
  al iniciar sesión y en las visitas, da o retira `dot_school_head` y escribe
  el código de centro. En las visitas escribe con la sesión de la propia
  persona, así que lo hace bajo el filtro `dot_allow_centre_change`, que
  `CentreLock` prevé para esto (ADR-0014). Lleva además una lista manual
  «usuario;código» para quien el directorio no reconozca.
- **Mentorías y asesorías** (`Access\Roster`): dos listas en Herramientas →
  Dotaciones, solo para la administración (`dot_manage_settings`, nonce). Una
  línea por persona, «usuario» o «usuario;código del CEP». Se guardan
  validadas en la opción `dot_roster`; una línea mal escrita o repetida se
  descarta entera.
- **Las listas se aplican cuando la persona entra** (`init`): recibe el perfil
  de su lista —y se la añade al sitio si no era miembro— y, si la línea lo
  trae, su CEP de referencia. Quien sale de la lista pierde ambos en su
  siguiente visita.
- La opción de usuario `dot_roster_role` recuerda qué perfil dio la lista:
  solo ese se retira, y los dados a mano en Usuarios no se tocan. Esa marca va
  bajo el mismo candado que el CEP (`CentreLock::keys()`).

## Consecuencias

### Positivas

- Dar de alta un curso entero es pegar una lista; darlo de baja, borrarla.
- Funciona para quien todavía no tiene cuenta.
- Nadie puede apuntarse solo: la lista la escribe la administración y la
  marca no la puede escribir la persona (`test-roster.php`).

### Negativas

- El perfil llega en la primera visita, no al guardar la lista: hasta entonces
  la persona no aparece en Usuarios con ese perfil.
- Una consulta más por visita con sesión: la opción es pequeña y va con
  autocarga para que no cueste una lectura aparte.
- El snippet del directorio no se puede probar fuera del sitio de destino.

### Neutras

- Si el centro de la cuenta de una mentoría ya es su CEP, basta su usuario en
  la lista, sin código (ADR-0010).

## Adenda (2026-12-03): comentarios y correo en las listas

- **Comentarios.** Lo que sigue a `#` en una línea no cuenta. El texto de cada
  lista se guarda tal cual se pegó en la opción `dot_roster_text`, sin
  autocarga, y es lo que vuelve a enseñar el formulario: así se agrupa por CEP
  y se anota de qué programa es cada persona, y una línea descartada sigue a
  la vista para corregirla. `dot_roster` guarda solo lo validado.
- **Correo.** En el sitio de destino el usuario de WordPress es el DNI, y
  las listas que mandan las áreas traen el usuario corporativo. Por eso la
  línea puede llevar el correo completo de la cuenta en lugar del usuario; se
  busca primero por usuario y luego por correo. No basta la parte anterior a
  la `@`. Cambiar el propio correo en el perfil exige confirmarlo desde la
  nueva dirección ([`send_confirmation_on_profile_email()`](https://developer.wordpress.org/reference/functions/send_confirmation_on_profile_email/)),
  así que nadie se apunta poniéndose el correo de otra persona
  (`test-roster.php`).
