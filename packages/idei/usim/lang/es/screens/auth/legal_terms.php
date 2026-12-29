<?php

return [
    'menu_title' => 'Términos Legales',
    'icon' => '📜',
    'title' => 'Términos y Condiciones Legales',
    'close' => 'Cerrar',
    'document' => <<<'MD'
## Términos de Uso, Licenciamiento y Privacidad

**Última actualización: diciembre de 2026**

### 1. Titularidad y naturaleza del proyecto

**USIM Framework** (*UI Services Implementation Model*) es una obra cuya titularidad institucional pertenece al **Instituto de Informática (IDEI)** de la **Facultad de Ciencias Exactas, Físicas y Naturales (FCEFyN)** de la **Universidad Nacional de San Juan (UNSJ)**, República Argentina.

Esta plataforma tiene fines académicos, de investigación, formación y desarrollo tecnológico. El contenido, los ejemplos, las APIs y las funcionalidades disponibles pueden modificarse o actualizarse como parte de la evolución continua del proyecto.

### 2. Registro de usuarios

Para acceder a ciertas funcionalidades, los usuarios pueden crear una cuenta proporcionando:

* nombre
* dirección de correo electrónico
* nombre de usuario (`@username`, cuando dicha modalidad esté habilitada)

El correo electrónico se utiliza exclusivamente para:

* identificar al usuario dentro de la plataforma
* validar la cuenta mediante código OTP inline (cuando esté configurado)
* permitir la recuperación de contraseña en caso de olvido
* enviar, de forma opcional, notificaciones o novedades relacionadas con la plataforma

El usuario es responsable de proporcionar una dirección de correo válida y mantener la confidencialidad de sus credenciales.

### 3. Comunicaciones

Los usuarios pueden optar voluntariamente por recibir notificaciones o novedades relacionadas con el proyecto o la plataforma. Esta opción es completamente opcional y puede desactivarse en cualquier momento.

### 4. Uso de los datos

Los datos proporcionados por los usuarios se utilizan únicamente para el funcionamiento de la plataforma. La información registrada no se vende ni se comparte con terceros y se limita al mínimo necesario para la gestión de cuentas de usuario.

### 5. Licencia del software y doble licenciamiento (Dual Licensing)

El framework, ejemplos y materiales de código fuente se distribuyen bajo un esquema de **doble licenciamiento**:

* **Software Libre (`GNU AGPL-3.0-or-later`):** disponible de forma gratuita bajo la **GNU Affero General Public License v3.0 o posterior** (`LICENSE.md`), que permite su uso, copia, modificación y redistribución siempre que las obras derivadas y las versiones modificadas ofrecidas a través de una red (SaaS) mantengan el código fuente correspondiente disponible bajo los mismos términos (Sección 13 de la AGPLv3).
* **Licencia Comercial / Convenio Institucional:** las empresas u organizaciones que deseen integrar USIM en productos propietarios, código cerrado o servicios SaaS comerciales sin quedar alcanzadas por las obligaciones de *copyleft* de la AGPLv3 pueden solicitar una licencia comercial o convenio de transferencia tecnológica ante el **IDEI — FCEFyN — UNSJ** (`idei.cefn@gmail.com`), conforme a `COMMERCIAL_LICENSE.md`.

### 6. Marcas e identidad institucional

Los nombres, siglas y logotipos **"USIM"**, **"USIM Framework"**, **"IDEI"**, **"Instituto de Informática"**, **"FCEFyN"** y **"UNSJ"** son propiedad exclusiva de la institución titular y **no** se otorgan bajo la licencia AGPLv3.

Cualquier bifurcación (*fork*), obra derivada o producto comercial basado en USIM debe adoptar un nombre distinto, eliminar los logotipos institucionales y evitar sugerir respaldo oficial de la UNSJ, conforme a `TRADEMARK.md`.

### 7. Contribuciones y Acuerdo de Licencia de Colaborador (CLA)

Las contribuciones externas (código, documentación, pruebas o parches) requieren aceptar el **Contributor License Agreement (`CLA.md`)**. Quien contribuye conserva sus derechos de autor, pero otorga al **IDEI — FCEFyN — UNSJ** una licencia para distribuir la contribución tanto bajo `AGPL-3.0-or-later` como bajo licencias comerciales/institucionales.

### 8. Disponibilidad del servicio

Esta plataforma se ofrece con fines académicos y tecnológicos. No se garantiza la disponibilidad permanente del servicio ni su continuidad indefinida. Los administradores del proyecto podrán modificar, actualizar o interrumpir el servicio en cualquier momento sin previo aviso.

### 9. Limitación de responsabilidad

El software, los ejemplos y los contenidos proporcionados en esta plataforma se ofrecen **“tal cual”**, sin garantías de ningún tipo, expresas o implícitas. La institución titular y los administradores del proyecto no se responsabilizan por daños directos o indirectos derivados del uso de la plataforma o del software proporcionado.

### 10. Administración de cuentas

Los administradores de la plataforma se reservan el derecho de suspender o eliminar cuentas de usuario en los siguientes casos:

* uso indebido de la plataforma
* actividades automatizadas no autorizadas (bots o scripts)
* generación de contenido malicioso o que afecte la seguridad o el funcionamiento del sistema
* cuentas inactivas durante períodos prolongados de tiempo

### 11. Aceptación de los términos

Al registrarse o utilizar la plataforma, el usuario declara haber leído y aceptar los presentes Términos de Uso, Licenciamiento y Privacidad. El uso continuado de la plataforma implica la aceptación de futuras actualizaciones de este documento.
MD,
];
