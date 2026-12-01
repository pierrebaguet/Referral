<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Referral\EventListeners;

use Referral\Controller\Front\ReferralLinkController;
use Referral\Referral;
use Referral\Service\CodeCheckLimiter;
use Referral\Service\ReferralCodeChecker;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Event\TheliaEvents;
use Thelia\Core\Event\TheliaFormEvent;

/**
 * Adds the optional "referral code" field to the sign-up form of the shop, prefilled from the link
 * the visitor came by. Every refusal says the same thing, whether the code exists or not.
 */
final readonly class RegisterFormListener implements EventSubscriberInterface
{
    public const FIELD = 'referral_code';
    public const FORM_NAME = 'flexybundle_form_customer_register_form';
    public const MAX_LENGTH = 20;

    public function __construct(
        private RequestStack $requestStack,
        private TranslatorInterface $translator,
        private ReferralCodeChecker $checker,
        private CodeCheckLimiter $limiter,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            TheliaEvents::FORM_AFTER_BUILD.'.'.self::FORM_NAME => ['addField', 128],
        ];
    }

    public function addField(TheliaFormEvent $event): void
    {
        $remembered = $this->requestStack->getMainRequest()?->getSession()->get(ReferralLinkController::SESSION_KEY);
        // A remembered code that cannot be used (programme off, code deactivated, unknown) is not shown: the
        // visitor of an old link would otherwise be refused until they cleared the field.
        $prefill = \is_string($remembered) && null !== $this->checker->findUsableCode($remembered, null) ? $remembered : null;

        $event->getForm()->getFormBuilder()->add(self::FIELD, TextType::class, [
            'required' => false,
            'label' => $this->translator->trans('Referral code', [], Referral::MESSAGE_DOMAIN),
            'data' => $prefill,
            'attr' => ['maxlength' => self::MAX_LENGTH, 'autocomplete' => 'off'],
            'constraints' => [
                new Length(max: self::MAX_LENGTH),
                new Callback($this->validate(...)),
            ],
        ]);
    }

    public function validate(mixed $value, ExecutionContextInterface $context): void
    {
        if (null === $value || '' === trim((string) $value)) {
            return;
        }

        // Over its budget of refusals, a client is not told so and its code is not checked: the account is
        // created without a referral (AttachReferralListener attaches nothing for it).
        $clientIp = $this->requestStack->getMainRequest()?->getClientIp();
        if ($this->limiter->isExhausted($clientIp)) {
            return;
        }

        $root = $context->getRoot();
        $email = $root instanceof \Symfony\Component\Form\FormInterface && $root->has('email') ? $root->get('email')->getData() : null;

        if (null === $this->checker->findUsableCode((string) $value, \is_string($email) ? $email : null)) {
            $this->limiter->recordRefusal($clientIp);
            $context->addViolation($this->translator->trans('This referral code cannot be used.', [], Referral::MESSAGE_DOMAIN));
        }
    }
}
