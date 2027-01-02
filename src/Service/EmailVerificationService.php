<?php



declare(strict_types=1);



namespace App\Service;



use Symfony\Contracts\Translation\TranslatorInterface;



/**

 * Vérification d'adresse e-mail par code à 6 chiffres envoyé par e-mail.

 * Le code est stocké hashé en base (fpa_email_codes), à usage unique, valable

 * 10 minutes, avec rate-limit de 60 s entre deux demandes. L'e-mail et la page

 * de saisie sont rendus dans la locale choisie par l'utilisateur.

 */

final class EmailVerificationService

{

    private const PURPOSE = 'email_verification';

    private const CODE_TTL_MINUTES = 10;



    /**

     * @param list<string> $enabledLocales

     */

    public function __construct(

        private readonly MailQueueService $mailQueue,

        private readonly EmailCodeService $codes,

        private readonly ?TranslatorInterface $translator = null,

        private readonly array $enabledLocales = [],

        private readonly string $defaultLocale = 'fr_FR',

    ) {

    }



    public function normalizeLocale(string $locale): string

    {

        $locale = str_replace('-', '_', trim($locale));

        if ($this->enabledLocales === []) {

            return in_array($locale, ['fr_FR', 'en_GB'], true) ? $locale : $this->defaultLocale;

        }



        return in_array($locale, $this->enabledLocales, true) ? $locale : $this->defaultLocale;

    }



    public function requestVerification(string $subjectId, string $email, string $locale = 'fr_FR'): void

    {

        $subjectId = trim($subjectId);

        $email = trim($email);

        $locale = $this->normalizeLocale($locale);



        if ($subjectId === '' || mb_strlen($subjectId) > 128) {

            throw new \InvalidArgumentException('Identifiant de compte invalide.');

        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {

            throw new \InvalidArgumentException('Adresse e-mail invalide.');

        }



        // Code à 6 chiffres : hashé en base, usage unique, TTL 10 min, rate-limit 60 s.

        $code = $this->codes->createCode(self::PURPOSE, $subjectId, $email);



        $subject = $this->translator !== null

            ? $this->translator->trans('email.verify.subject', [], 'messages', $locale)

            : 'FrankenPHP Admin — confirmez votre adresse e-mail';

        $this->mailQueue->queue(

            $email,

            $subject,

            'email_verification',

            'account',

            [

                'code' => $code,

                'expires_minutes' => self::CODE_TTL_MINUTES,

                'locale' => $locale,

            ],

        );

    }



    /**

     * Vérifie le code saisi : true s'il est valide (et marqué comme utilisé), false sinon.

     */

    public function verifyCode(string $subjectId, string $email, string $code): bool

    {

        $code = preg_replace('/\D/', '', $code);



        return $code !== '' && $this->codes->verify(self::PURPOSE, trim($subjectId), trim($email), $code);

    }

}

