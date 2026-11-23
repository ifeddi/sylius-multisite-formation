## Ticket

Closes #

## Résumé

<!-- Ce qui change et pourquoi, en quelques lignes. -->

## Process agentique suivi

- [ ] Exploration en lecture seule (rapport de l'agent `explorer`)
- [ ] Plan validé par un humain avant le code
- [ ] Implémentation par petits incréments, avec des tests
- [ ] Contrôles verts : ECS, PHPStan niveau 9, PHPUnit
- [ ] Relecture par un second agent (diff fournie), points bloquants et importants corrigés
- [ ] Si le ticket porte le label `behat` : scénarios générés (`make behat-generate ISSUE=N`), validés par un humain AVANT le plan, puis verts (`make behat`) ; un scénario laissé `@todo` est justifié dans la description

## Sécurité

- [ ] Aucun secret, jeton ou valeur sensible dans le code, la documentation ou les messages
- [ ] Aucun changement non voulu dans `vendor/`, les migrations déjà appliquées, `.claude/`, `.github/` ou `scripts/` (ou changement validé par le propriétaire)

## Documentation

- [ ] Documentation à jour (README, `docs/formation/`)
