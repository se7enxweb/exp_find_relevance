# Installing exp_find_relevance

1. Require the package: `composer require se7enxweb/exp_find_relevance`
   (or clone it into `extension/exp_find_relevance`).
2. Activate ezfind and the extension in `settings/override/site.ini.append.php`:

   ```ini
   [ExtensionSettings]
   ActiveExtensions[]=ezfind
   ActiveExtensions[]=exp_find_relevance
   ```

3. Regenerate autoloads and clear the INI and template override caches:

   ```bash
   php bin/php/ezpgenerateautoloads.php -e
   php bin/php/ezcache.php --clear-tag=ini --clear-id=template-override
   ```

   On a server that runs PHP-FPM, reload it so the web runtime sees the new classes.
4. Optional, for `content/search`: `site.ini [SearchSettings] SearchEngine=expFindRelevanceSolr` and
   `exp_find_relevance.ini [SearchModule] Profile=<name>`.
5. Optional: give the policy `exp_find_relevance/explain` to search editors; include
   `rules/exp-find-relevance.rules` in your request-shield rules.

Nothing is installed in the database and the Solr schema is not changed.

## Check

```bash
php extension/exp_find_relevance/bin/php/explain.php --list
php extension/exp_find_relevance/bin/php/explain.php --profile=balanced "a search your site has results for"
```

The second command prints two rankings. "no answer from Solr" means `[SolrSettings] SearchServerURI` (or
ezfind's `solr.ini`) does not point at a running core.

## Remove

Remove the `ActiveExtensions[]` line (and `SearchEngine=expFindRelevanceSolr` if you set it), regenerate
autoloads and clear the caches.
