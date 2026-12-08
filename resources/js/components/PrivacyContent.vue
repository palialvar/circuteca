<script>
export default { name: 'PrivacyContent' };
</script>

<template>
    <div class="privacy-content">
        <p class="small">Última actualización: 8 de diciembre de 2026.</p>
        <p>Circuteca trata datos personales para administrar las cuentas y permitir la organización de bibliotecas, los préstamos y regalos de libros, la comunicación entre usuarios y la participación en Comunidad.</p>

        <section aria-labelledby="privacy-data">
            <h3 id="privacy-data">Datos que recopilamos</h3>
            <p>Guardamos el nombre de usuario, correo electrónico, contraseña protegida mediante hash y, cuando los proporcionás, tu localidad y foto de perfil. También almacenamos los libros de tu biblioteca y wishlist, sus estados, las solicitudes e intercambios, la actividad de tu cuenta y los mensajes, imágenes, publicaciones y comentarios que compartís.</p>
        </section>
        <section aria-labelledby="privacy-visibility">
            <h3 id="privacy-visibility">Visibilidad de la información</h3>
            <p>Los ejemplares marcados como privados no se muestran a otras personas. Los libros ofrecidos para regalo pueden aparecer en el catálogo público junto con tu nombre de usuario y localidad. Las personas que aceptás en Tu Círculo pueden consultar la información habilitada de tu perfil, incluido tu correo electrónico, tu wishlist y los ejemplares no privados de tu biblioteca.</p>
        </section>
        <section aria-labelledby="privacy-messages">
            <h3 id="privacy-messages">Mensajes y Comunidad</h3>
            <p>Los chats y sus imágenes están destinados a los participantes de cada conversación. Las publicaciones y comentarios de Comunidad son visibles para las cuentas habilitadas para acceder a ese espacio, incluida la administración. Evitá compartir información sensible o datos personales de terceros sin autorización.</p>
        </section>
        <section aria-labelledby="privacy-camera">
            <h3 id="privacy-camera">Cámara e imágenes</h3>
            <p>Si utilizás el escáner de ISBN, solicitamos permiso para acceder a la cámara y reconocer el código del libro. Las imágenes que adjuntás voluntariamente como foto de perfil, portada, mensaje o publicación se almacenan para ofrecer esas funciones.</p>
        </section>
        <section aria-labelledby="privacy-providers">
            <h3 id="privacy-providers">Servicios externos</h3>
            <p>Circuteca utiliza Google Books para consultar información bibliográfica y servicios de alojamiento y almacenamiento, como Laravel Cloud y Netlify. Estos proveedores pueden tratar los datos necesarios para prestar sus servicios. Las búsquedas bibliográficas envían a Google Books los términos o ISBN consultados.</p>
        </section>
        <section aria-labelledby="privacy-device">
            <h3 id="privacy-device">Almacenamiento en el dispositivo</h3>
            <p>Utilizamos cookies y almacenamiento del navegador para mantener la sesión, recordar preferencias y avisos cerrados y permitir el funcionamiento de la aplicación instalada.</p>
        </section>
        <section aria-labelledby="privacy-rights">
            <h3 id="privacy-rights">Conservación y derechos</h3>
            <p>Conservamos los datos necesarios para prestar el servicio y atender obligaciones legales o reclamos. Podés solicitar información sobre tus datos, su acceso, corrección, actualización o eliminación escribiendo a <a href="mailto:circuteca@gmail.com">circuteca@gmail.com</a>. Cada solicitud se evaluará conforme a la normativa aplicable.</p>
        </section>
        <section aria-labelledby="privacy-minors">
            <h3 id="privacy-minors">Usuarios menores de edad</h3>
            <p>Recomendamos el acompañamiento de una persona adulta responsable, especialmente al compartir información personal, conversar con otros usuarios o coordinar encuentros para intercambiar libros.</p>
        </section>
        <p>Las modificaciones de esta política se publicarán en esta sección, indicando su fecha de actualización.</p>
    </div>
</template>

<style scoped>
.privacy-content { line-height: 1.65; }
.privacy-content section + section { margin-top: 24px; }
.privacy-content h3 { margin: 0 0 12px; font-size: 1.125rem; font-weight: 700; color: var(--circuteca-green); }
.privacy-content p { margin: 0 0 12px; }
.privacy-content a { overflow-wrap: anywhere; }
</style>
