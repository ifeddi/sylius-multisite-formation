<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Ticket;

/** Le texte du ticket ne permet pas d'extraire des critères d'acceptation. */
final class TicketParsingException extends \RuntimeException
{
    public static function invalidEncoding(): self
    {
        return new self('Le texte du ticket n\'est pas de l\'UTF-8 valide.');
    }

    public static function tooManyCriteria(int $count, int $max): self
    {
        return new self(sprintf('Trop de critères d\'acceptation : %d (maximum %d). Scinder le ticket.', $count, $max));
    }

    public static function criterionTooLong(int $position, int $length, int $max): self
    {
        return new self(sprintf('Le critère n°%d est trop long : %d caractères (maximum %d). Le raccourcir ou le scinder.', $position, $length, $max));
    }

    public static function missingSection(): self
    {
        return new self(sprintf('Section « %s » introuvable dans le ticket (titre de niveau 2 ou 3 attendu).', AcceptanceCriteriaParser::SECTION_TITLE));
    }

    public static function noCriteria(): self
    {
        return new self(sprintf('Aucun critère d\'acceptation (« - [ ] texte ») dans la section « %s ».', AcceptanceCriteriaParser::SECTION_TITLE));
    }
}
