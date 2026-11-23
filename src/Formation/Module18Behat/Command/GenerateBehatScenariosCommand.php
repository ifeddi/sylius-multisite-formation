<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Command;

use App\Formation\Module18Behat\Feature\FeatureRenderer;
use App\Formation\Module18Behat\Feature\FeatureWriteException;
use App\Formation\Module18Behat\Feature\FeatureWriter;
use App\Formation\Module18Behat\Feature\WriteStatus;
use App\Formation\Module18Behat\Ticket\AcceptanceCriteriaParser;
use App\Formation\Module18Behat\Ticket\TicketParsingException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Formation M18 : génère un fichier Gherkin (squelettes @todo) à partir des critères d'acceptation d'un ticket.
 *
 *   bin/console formation:behat:generate 28 --file=ticket.md --dry-run   # simulation : rien n'est écrit
 *   bin/console formation:behat:generate 28 --file=ticket.md             # écrit features/Formation/ticket-28.feature
 *   gh issue view 28 --json body -q .body | bin/console formation:behat:generate 28 --file=-
 *
 * Aucun appel réseau : le texte du ticket vient d'un fichier ou de l'entrée standard.
 * Le fichier est produit sans horodatage : relancer la commande ne change rien (idempotence).
 */
#[AsCommand(name: 'formation:behat:generate', description: 'Génère les squelettes de scénarios Behat (@todo) depuis les critères d\'acceptation d\'un ticket')]
final class GenerateBehatScenariosCommand extends Command
{
    /** Taille maximale du texte d'un ticket lu (1 Mio) : un corps d'issue GitHub dépasse rarement 65 Kio. */
    private const MAX_INPUT_BYTES = 1_048_576;

    public function __construct(
        private readonly AcceptanceCriteriaParser $parser,
        private readonly FeatureRenderer $renderer,
        private readonly FeatureWriter $writer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('issue', InputArgument::REQUIRED, 'Numéro de l\'issue GitHub (entier supérieur ou égal à 1)')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Fichier Markdown contenant le corps du ticket ("-" : entrée standard)')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Titre de la fonctionnalité (défaut : « Ticket #N »)')
            ->addOption('output-dir', null, InputOption::VALUE_REQUIRED, 'Dossier de sortie : features ou un sous-dossier, relatif à la racine du projet', FeatureWriter::DEFAULT_OUTPUT_DIR)
            ->addOption('force', null, InputOption::VALUE_NONE, 'Écraser le fichier .feature s\'il existe avec un contenu différent')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simuler : afficher le fichier qui serait produit sans rien écrire')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $issue = $this->parseIssue($input->getArgument('issue'));
        if (null === $issue) {
            $io->error('Numéro d\'issue invalide : un entier supérieur ou égal à 1 est attendu (exemple : formation:behat:generate 28 --file=ticket.md).');

            return Command::FAILURE;
        }

        $file = $input->getOption('file');
        if (!is_string($file) || '' === trim($file)) {
            $io->error('L\'option --file est obligatoire : chemin d\'un fichier Markdown contenant le ticket, ou « - » pour l\'entrée standard.');

            return Command::FAILURE;
        }

        $markdown = $this->readTicket($input, $file);
        if (null === $markdown) {
            $io->error('Fichier du ticket introuvable, illisible ou trop volumineux (--file).');

            return Command::FAILURE;
        }

        $title = $input->getOption('title');
        $title = is_string($title) ? $title : '';
        $outputDir = $input->getOption('output-dir');
        $outputDir = is_string($outputDir) ? $outputDir : FeatureWriter::DEFAULT_OUTPUT_DIR;
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');

        try {
            $criteria = $this->parser->parse($markdown);
            $content = $this->renderer->render($issue, $title, $criteria);
            $result = $this->writer->write($issue, $content, $outputDir, $force, $dryRun);
        } catch (TicketParsingException|FeatureWriteException $exception) {
            // block() de SymfonyStyle échappe déjà le texte (paramètre $escape = true) : ne pas échapper une seconde fois
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $path = $result->relativePath;
        $count = count($criteria);

        if ($dryRun) {
            $io->note(sprintf('SIMULATION : %s serait %s (%d scénario(s)). Aucune écriture.', $path, $this->describeStatus($result->status), $count));
            if (WriteStatus::WouldOverwrite === $result->status) {
                $io->note('Le fichier existant diffère : un lancement réel exigerait --force.');
            }
            $io->writeln($content, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        if (WriteStatus::UpToDate === $result->status) {
            $io->success(sprintf('%s est déjà à jour (%d scénario(s)) : rien à écrire.', $path, $count));

            return Command::SUCCESS;
        }

        $io->success(sprintf('%s %s : %d scénario(s) @todo.', $path, $this->describeStatus($result->status), $count));
        $io->text([
            'Suite : compléter les étapes « TODO » de chaque scénario, puis retirer l\'étiquette @todo pour qu\'il soit exécuté.',
            'Voir docs/formation/behat.md.',
        ]);

        return Command::SUCCESS;
    }

    private function parseIssue(mixed $value): ?int
    {
        if (!is_string($value) || 1 !== preg_match('/^\d{1,9}$/', $value)) {
            return null;
        }

        $issue = (int) $value;

        return $issue >= 1 ? $issue : null;
    }

    private function describeStatus(WriteStatus $status): string
    {
        return match ($status) {
            WriteStatus::Created => 'créé',
            WriteStatus::Overwritten, WriteStatus::WouldOverwrite => 'remplacé',
            WriteStatus::UpToDate => 'laissé tel quel (déjà à jour)',
        };
    }

    /** Lit le ticket ; null si la source est introuvable, illisible ou trop volumineuse (sans révéler de chemin). */
    private function readTicket(InputInterface $input, string $file): ?string
    {
        if ('-' === $file) {
            $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
            $contents = stream_get_contents($stream ?? \STDIN, self::MAX_INPUT_BYTES + 1);
        } else {
            if (!is_file($file) || !is_readable($file)) {
                return null;
            }
            $contents = file_get_contents($file, false, null, 0, self::MAX_INPUT_BYTES + 1);
        }

        if (false === $contents || strlen($contents) > self::MAX_INPUT_BYTES) {
            return null;
        }

        return $contents;
    }
}
