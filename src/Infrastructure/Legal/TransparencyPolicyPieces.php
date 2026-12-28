<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyUseDTO;
use App\Domain\PersonalData\PersonalDataLegalBasis;

/**
 * What the privacy policy says about the transparency portal (transparency#81). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * Whoever changes who sees a part of the portal, what is kept or what an erasure leaves goes over these
 * texts too.
 */
final class TransparencyPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function uses(): array
    {
        return [
            new PolicyUseDTO(
                key: 'transparency.portal',
                title: 'Portal de transparencia',
                data: 'Las solicitudes de documentación o información a la junta y su respuesta, las propuestas para el orden del día y su respuesta, y el nombre, el cargo y las fechas de quienes forman la junta. Los cargos los ven los socios o cualquiera, según decida la asociación, que también puede no mostrarlos. Si el cargo está unido a su cuenta, el portal enlaza su perfil a quien pueda verlo. Al terminar un cargo, el nombre deja de verse en el portal y solo lo ve quien lo gestiona. Las solicitudes y las propuestas nunca son públicas. Solo las ven quien las hizo y quien gestiona el portal. Guardamos quién respondió cada solicitud o propuesta, y solo lo ve quien gestiona el portal. Los documentos, como las actas, pueden nombrar a personas y solo los ven los socios, salvo los estatutos y las normas de régimen interno, que la asociación puede hacer públicos. El organismo y la finalidad de las subvenciones que recibe la asociación pueden nombrar a personas. Los ven los socios o cualquiera, según decida la asociación, que también puede no mostrarlos. Quien gestiona el portal ve además los borradores y las subvenciones que no se muestran, también las que ya no constan como concedidas.',
                legalBasis: 'Obligación legal de atender el derecho de los socios a la información y a consultar la documentación de la asociación, como las actas (art. 6.1.c RGPD y arts. 14.2 y 21.b de la Ley Orgánica 1/2002), para las solicitudes y esa documentación. Ejecución de la relación asociativa (art. 6.1.b) para las propuestas. Interés legítimo en informar de quién forma la junta, también a quien no es socio si la asociación lo decide, en dar a conocer sus normas y los demás documentos, en dar cuenta de las subvenciones que recibe y en saber quién respondió cada cosa (art. 6.1.f), para los cargos, las normas, los demás documentos, las subvenciones y las respuestas.',
                legalBases: [PersonalDataLegalBasis::LegalObligation, PersonalDataLegalBasis::Contract, PersonalDataLegalBasis::LegitimateInterests],
                mandatory: 'No. Solo si quiere pedir o proponer algo. Si forma parte de la junta, su nombre y su cargo sí.',
                retention: 'Las solicitudes y las propuestas, con su respuesta, mientras exista la cuenta de quien las hizo. Si se anonimiza la cuenta de quien las respondió, se quedan sin decir quién fue. El nombre de quien tuvo un cargo se guarda como historial de la junta. Si el cargo está ligado a una cuenta y esta se anonimiza, el nombre se borra cuando pasa el plazo de los socios desde que lo dejó, salvo que la asociación haya desactivado ese plazo. Quedan el cargo y las fechas. Si el cargo no estaba ligado a una cuenta, hay que pedir que se borre. Los documentos y las subvenciones, hasta que la asociación los borra, también los que están en borrador o ya no se ven en el portal. Los estatutos y las normas que han estado en vigor se conservan como historial. Borrar una cuenta no cambia lo que dicen.',
            ),
        ];
    }

    public function retention(): array
    {
        return [
            new PolicyLineDTO('<strong>Junta directiva:</strong> El nombre de quien tuvo un cargo se conserva como historial. Si su cuenta se anonimiza, se borra cuando pasa el plazo de los socios desde que dejó el cargo, salvo que la asociación haya desactivado ese plazo.', order: 1),
            new PolicyLineDTO('<strong>Registro de solicitudes y propuestas al portal de transparencia:</strong> Mientras exista la cuenta.', order: 2),
            new PolicyLineDTO('<strong>Documentos y subvenciones del portal de transparencia:</strong> Hasta que la asociación los borra. Los estatutos y las normas que han estado en vigor se conservan como historial.', order: 3),
        ];
    }

    public function recipients(): array
    {
        return [
            new PolicyLineDTO('Los socios, o cualquier persona si la asociación lo decide, que pueden ver el nombre y el cargo de quienes forman la junta.'),
            new PolicyLineDTO('Los socios, que pueden ver los documentos del portal de transparencia, como las actas, y las subvenciones que recibe la asociación. Cualquier persona puede ver también las subvenciones, los estatutos y las normas de régimen interno si la asociación lo decide. Todos ellos pueden nombrar a personas.'),
        ];
    }
}
