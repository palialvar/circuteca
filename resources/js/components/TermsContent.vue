<script>
export default { name: 'TermsContent' };
</script>

<template>
    <div class="terms-content">
        <section aria-labelledby="terms-agreements">
            <h3 id="terms-agreements">Préstamos, regalos y acuerdos entre usuarios</h3>
            <p>Circuteca facilita el contacto entre personas para organizar sus bibliotecas y coordinar préstamos, regalos e intercambios de libros. Los acuerdos sobre entrega, devolución, plazos, conservación y eventuales gastos se realizan directamente entre los usuarios involucrados.</p>
            <p>Circuteca no garantiza el cumplimiento de esos acuerdos ni ofrece un seguro sobre los ejemplares. La persona que recibe un libro en préstamo debe cuidarlo y devolverlo según lo acordado con su propietario. La falta de devolución, pérdida, deterioro o incumplimiento deberá ser tratado entre las personas involucradas, sin perjuicio de los derechos y responsabilidades que establezca la legislación aplicable.</p>
        </section>
        <section aria-labelledby="terms-messages">
            <h3 id="terms-messages">Mensajes y convivencia</h3>
            <p>Cada usuario es responsable de los mensajes, imágenes y demás contenidos que comparte mediante el chat. Está prohibido utilizar Circuteca para acosar, amenazar, discriminar, cometer fraudes, compartir contenido ilícito o divulgar datos personales de terceros sin autorización.</p>
            <p>Circuteca no garantiza la veracidad de las manifestaciones de otros usuarios. Ante una conducta inapropiada, podés utilizar la opción «Reportar Problema» o escribir a <a href="mailto:circuteca@gmail.com">circuteca@gmail.com</a>. Los reportes podrán dar lugar a medidas de moderación, incluida la suspensión o desactivación de cuentas, según corresponda.</p>
        </section>
        <section aria-labelledby="terms-minors">
            <h3 id="terms-minors">Uso por personas menores de edad</h3>
            <p>Se recomienda que las personas menores de 18 años utilicen Circuteca con el acompañamiento y la supervisión de una persona adulta responsable. Cuando corresponda legalmente, deberán contar con la autorización de sus representantes legales.</p>
            <p>La coordinación y realización de encuentros para entregar o recibir libros deberá contar con la intervención de una persona adulta responsable. Se recomienda evitar compartir domicilios particulares u otros datos sensibles y acordar las entregas en lugares públicos y seguros.</p>
        </section>
        <section aria-labelledby="terms-scope">
            <h3 id="terms-scope">Alcance de estas condiciones</h3>
            <p>Estas condiciones no excluyen ni limitan las obligaciones o responsabilidades que legalmente correspondan a Circuteca, ni implican una renuncia a derechos reconocidos por la legislación aplicable.</p>
        </section>
    </div>
</template>

<style scoped>
.terms-content { line-height: 1.65; }
.terms-content section + section { margin-top: 24px; }
.terms-content h3 { margin: 0 0 12px; font-size: 1.125rem; font-weight: 700; color: var(--circuteca-green); }
.terms-content p { margin: 0 0 12px; }
.terms-content a { overflow-wrap: anywhere; }
</style>
