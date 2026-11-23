<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Ticket;

/**
 * Formation M18 : extrait les critères d'acceptation du corps d'un ticket GitHub (Markdown).
 *
 * Classe pure, sans entrée-sortie. Ne lit QUE la section « Critères d'acceptation », titre de niveau 2 (« ## », tickets
 * du projet) ou 3 (« ### », formulaires d'issue GitHub), jusqu'au prochain titre de niveau inférieur ou égal à celui
 * qui l'a ouverte (ouverte en « ## » : fin à « # » ou « ## » ; ouverte en « ### » : fin à « ### », « ## » ou « # »).
 * Les commentaires HTML « <!-- ... --> » (invisibles sur GitHub) sont retirés avant l'analyse ; un commentaire non
 * fermé retire le reste du texte. Les autres cases à cocher du ticket (simulation agentique, définition de terminé) ne sont
 * pas des critères. Un critère est un élément de liste « - [ ] texte » ou « - [x] texte » ; les lignes de
 * continuation, indentées d'au moins deux espaces, sont jointes par un espace (une sous-case indentée est donc
 * jointe à son critère parent, pas comptée à part). Les blocs de code clôturés (``` ou ~~~) ne contiennent ni
 * titre de fin de section ni début de critère, mais leur contenu indenté reste dans le critère qui les contient.
 */
final class AcceptanceCriteriaParser
{
    public const SECTION_TITLE = '## Critères d\'acceptation';

    /** Nombre maximal de critères d'un ticket (au-delà, le ticket est refusé). */
    public const MAX_CRITERIA = 200;

    /** Longueur maximale d'un critère en caractères, mesurée après jonction des lignes et avant nettoyage. */
    public const MAX_CRITERION_LENGTH = 2000;

    private const SECTION_PATTERN = '/^(#{2,3})[ \t]+Crit[èe]res d[\'’]acceptation[ \t]*$/iu';

    private const HEADING_PATTERN = '/^(#{1,6})[ \t]/';

    private const ITEM_PATTERN = '/^[-*+][ \t]+\[[ xX]\][ \t]+(.*)$/u';

    private const CONTINUATION_PATTERN = '/^(?: {2,}|\t)\S/';

    /** Marqueurs (zone d'usage privé d'Unicode) qui protègent les extraits de code pendant le nettoyage. */
    private const PLACEHOLDER_START = "\u{E000}";

    private const PLACEHOLDER_END = "\u{E001}";

    /**
     * @return non-empty-list<string> les critères, dans l'ordre du ticket, sans Markdown
     *
     * @throws TicketParsingException
     */
    public function parse(string $markdown): array
    {
        if (!mb_check_encoding($markdown, 'UTF-8')) {
            throw TicketParsingException::invalidEncoding();
        }

        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        $markdown = preg_replace('/^\x{FEFF}/u', '', $markdown) ?? $markdown;
        $markdown = str_replace([self::PLACEHOLDER_START, self::PLACEHOLDER_END], '', $markdown);
        $markdown = $this->stripHtmlComments($markdown);

        $rawItems = $this->extractRawItems(explode("\n", $markdown));

        // Le texte d'un ticket est une donnée non fiable : bornes avant tout nettoyage.
        if (count($rawItems) > self::MAX_CRITERIA) {
            throw TicketParsingException::tooManyCriteria(count($rawItems), self::MAX_CRITERIA);
        }
        foreach ($rawItems as $index => $raw) {
            $length = mb_strlen($raw);
            if ($length > self::MAX_CRITERION_LENGTH) {
                throw TicketParsingException::criterionTooLong($index + 1, $length, self::MAX_CRITERION_LENGTH);
            }
        }

        $criteria = [];
        foreach ($rawItems as $raw) {
            $text = $this->clean($raw);
            if ('' !== $text) {
                $criteria[] = $text;
            }
        }

        if ([] === $criteria) {
            throw TicketParsingException::noCriteria();
        }

        return $criteria;
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     *
     * @throws TicketParsingException
     */
    private function extractRawItems(array $lines): array
    {
        $inSection = false;
        $sectionLevel = 0;
        $found = false;
        $items = [];
        $current = null;
        $fence = null; // [caractère, longueur] du bloc de code clôturé (``` ou ~~~) en cours

        foreach ($lines as $line) {
            $line = rtrim($line);

            // Un titre ou une case à cocher à l'intérieur d'un bloc de code clôturé n'a aucune valeur structurelle.
            $inFenceBefore = null !== $fence;
            $fence = $this->updateFence($fence, $line);
            $isStructural = !$inFenceBefore && null === $fence;

            if (!$inSection) {
                if ($isStructural && 1 === preg_match(self::SECTION_PATTERN, $line, $heading)) {
                    $inSection = true;
                    $sectionLevel = strlen($heading[1]);
                    $found = true;
                }

                continue;
            }

            if ($isStructural && 1 === preg_match(self::HEADING_PATTERN, $line, $heading) && strlen($heading[1]) <= $sectionLevel) {
                break;
            }

            if ($isStructural && 1 === preg_match(self::ITEM_PATTERN, $line, $matches)) {
                if (null !== $current) {
                    $items[] = $current;
                }
                $current = $matches[1];

                continue;
            }

            // Ligne vide dans un bloc de code : le critère en cours continue.
            if ('' === $line && null !== $fence) {
                continue;
            }

            // Les lignes indentées (y compris dans un bloc de code) prolongent le critère ; une sous-case « - [ ] »
            // indentée n'est PAS un critère à part : elle est jointe au critère parent.
            if (null !== $current && 1 === preg_match(self::CONTINUATION_PATTERN, $line)) {
                $current .= ' ' . trim($line);

                continue;
            }

            if (null !== $current) {
                $items[] = $current;
                $current = null;
            }
        }

        if (null !== $current) {
            $items[] = $current;
        }

        if (!$found) {
            throw TicketParsingException::missingSection();
        }

        return $items;
    }

    /**
     * Met à jour l'état « dans un bloc de code clôturé » (ouverture par ``` ou ~~~, fermeture par le même caractère,
     * au moins aussi long). Retourne null hors bloc ; la ligne d'ouverture et celle de fermeture comptent comme
     * non structurelles (le bloc est « ouvert » pour l'une, « était ouvert » pour l'autre).
     *
     * @param array{string, int}|null $fence
     *
     * @return array{string, int}|null
     */
    private function updateFence(?array $fence, string $line): ?array
    {
        if (1 !== preg_match('/^\s*(`{3,}|~{3,})(.*)$/u', $line, $matches)) {
            return $fence;
        }

        $char = $matches[1][0];
        $length = strlen($matches[1]);

        if (null === $fence) {
            // une ouverture en accents graves ne peut pas contenir d'autre accent grave (sinon : code en ligne)
            if ('`' === $char && str_contains($matches[2], '`')) {
                return null;
            }

            return [$char, $length];
        }

        if ($char === $fence[0] && $length >= $fence[1] && '' === trim($matches[2])) {
            return null;
        }

        return $fence;
    }

    /**
     * Retire les commentaires HTML « <!-- ... --> » (multilignes compris) ; un commentaire non fermé emporte le
     * reste du texte. Parcours linéaire (une expression régulière à repli serait quadratique sur « <!--<!--<!-- »).
     */
    private function stripHtmlComments(string $text): string
    {
        $out = '';
        $offset = 0;

        while (false !== ($start = strpos($text, '<!--', $offset))) {
            $out .= substr($text, $offset, $start - $offset);
            $end = strpos($text, '-->', $start + 4);
            if (false === $end) {
                return $out;
            }
            $offset = $end + 3;
        }

        return $out . substr($text, $offset);
    }

    /**
     * Retire le Markdown en ligne et normalise les espaces ; les accents et les guillemets sont conservés.
     *
     * Tous les traitements sont linéaires : pas d'expression régulière « lazy » dont la fermeture est facultative
     * (elle rescanne la fin du texte à chaque ouvrant : quadratique sur « **a **a **a »).
     */
    private function clean(string $text): string
    {
        $codeSpans = [];
        $text = $this->extractCodeSpans($text, $codeSpans);

        // images et liens : on garde le texte (les classes excluent « [ ] ( ) » : chaque ouvrant ne rescanne pas la fin)
        $text = preg_replace('/!?\[([^\[\]]*)\]\([^()]*\)/u', '$1', $text) ?? $text;

        $text = $this->stripEmphasis($text, '**', false);
        $text = $this->stripEmphasis($text, '__', false);
        $text = $this->stripEmphasis($text, '~~', false);
        $text = $this->stripEmphasis($text, '*', true);
        $text = $this->stripEmphasis($text, '_', true);

        $text = preg_replace_callback(
            '/' . self::PLACEHOLDER_START . '(\d+)' . self::PLACEHOLDER_END . '/u',
            static fn (array $matches): string => $codeSpans[(int) $matches[1]] ?? '',
            $text,
        ) ?? $text;

        $text = preg_replace('/\p{Cc}/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Remplace chaque extrait de code (`...`, ``...``) par un marqueur et mémorise son contenu. Règle de CommonMark :
     * la fermeture est la prochaine suite d'accents graves de MÊME longueur ; sans fermeture, la suite reste du texte.
     *
     * @param list<string> $spans
     */
    private function extractCodeSpans(string $text, array &$spans): string
    {
        if (!str_contains($text, '`') || false === preg_match_all('/`+/', $text, $matches, \PREG_OFFSET_CAPTURE)) {
            return $text;
        }

        $runs = $matches[0];
        $count = count($runs);
        $out = '';
        $cursor = 0;
        $unclosed = []; // longueurs de suite pour lesquelles aucune fermeture n'existe plus
        $k = 0;

        while ($k < $count) {
            [$run, $offset] = $runs[$k];
            $length = strlen($run);

            $close = null;
            if (!isset($unclosed[$length])) {
                for ($j = $k + 1; $j < $count; ++$j) {
                    if (strlen($runs[$j][0]) === $length) {
                        $close = $j;

                        break;
                    }
                }
            }

            if (null === $close) {
                $unclosed[$length] = true;
                ++$k;

                continue;
            }

            $contentStart = $offset + $length;
            $spans[] = trim(substr($text, $contentStart, $runs[$close][1] - $contentStart));
            $out .= substr($text, $cursor, $offset - $cursor) . self::PLACEHOLDER_START . (count($spans) - 1) . self::PLACEHOLDER_END;
            $cursor = $runs[$close][1] + $length;
            $k = $close + 1;
        }

        return $out . substr($text, $cursor);
    }

    /**
     * Retire les marqueurs d'emphase appariés ($marker : « ** », « __ », « ~~ », « * » ou « _ »), en gardant le
     * texte. L'ouvrant doit précéder un caractère non blanc, la fermeture suivre un caractère non blanc ; pour « * »
     * et « _ » (emphase simple), les frontières de mot sont aussi respectées (« snake_case » reste intact).
     * Un ouvrant sans fermeture plus loin reste du texte, et les suivants aussi : parcours linéaire.
     */
    private function stripEmphasis(string $text, string $marker, bool $single): string
    {
        if (substr_count($text, $marker) < 2) {
            return $text;
        }

        $chars = mb_str_split($text);
        $count = count($chars);
        $width = strlen($marker);
        $out = [];
        $i = 0;

        while ($i < $count) {
            if ($this->markerAt($chars, $i, $marker) && $this->canOpen($chars, $i, $marker, $single)) {
                $closer = null;
                for ($j = $i + $width + 1; $j + $width <= $count; ++$j) {
                    if ($this->markerAt($chars, $j, $marker) && $this->canClose($chars, $j, $marker, $single)) {
                        $closer = $j;

                        break;
                    }
                }

                if (null === $closer) {
                    // plus aucune fermeture possible : ni pour cet ouvrant, ni pour les suivants
                    $out[] = implode('', array_slice($chars, $i));

                    break;
                }

                $out[] = implode('', array_slice($chars, $i + $width, $closer - $i - $width));
                $i = $closer + $width;

                continue;
            }

            $out[] = $chars[$i];
            ++$i;
        }

        return implode('', $out);
    }

    /** @param list<string> $chars */
    private function markerAt(array $chars, int $index, string $marker): bool
    {
        return $chars[$index] === $marker[0] && (1 === strlen($marker) || ($chars[$index + 1] ?? null) === $marker[1]);
    }

    /** @param list<string> $chars */
    private function canOpen(array $chars, int $index, string $marker, bool $single): bool
    {
        $next = $chars[$index + strlen($marker)] ?? null;
        if (null === $next || $this->isSpace($next)) {
            return false;
        }
        if (!$single) {
            return true;
        }

        $previous = $index > 0 ? $chars[$index - 1] : null;

        return $next !== $marker && (null === $previous || !($this->isWord($previous) || $previous === $marker));
    }

    /** @param list<string> $chars */
    private function canClose(array $chars, int $index, string $marker, bool $single): bool
    {
        $previous = $chars[$index - 1];
        if ($this->isSpace($previous)) {
            return false;
        }
        if (!$single) {
            return true;
        }

        $next = $chars[$index + 1] ?? null;

        return $previous !== $marker && (null === $next || !($this->isWord($next) || $next === $marker));
    }

    private function isSpace(string $char): bool
    {
        return 1 === preg_match('/^\s$/u', $char);
    }

    private function isWord(string $char): bool
    {
        return 1 === preg_match('/^\w$/u', $char);
    }
}
