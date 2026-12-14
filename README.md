# Exponential Find Relevance (exp_find_relevance)

Better search ranking for content sites that search with ezfind (Solr). You describe a ranking once, as a
named **relevance profile** in an INI file, and use it from templates, from `content/search` and from the command
line. An **explain view** shows the same search without and with the profile, side by side, with Solr's score
explanation for every hit, so editors can see why a page ranks where it does.

## What it solves

Out of the box, Solr ranks by text relevance only. On a content site that is often not what visitors want:

| Problem | What a profile does |
|---|---|
| A five-year-old article outranks this month's article on the same topic | **Recency decay**: the score is multiplied by `recip(age, 1/half-life, 1, 1)`. With a half-life of 60 days a two-month-old page keeps half its boost; an optional floor keeps old pages findable. Any date field works (`meta_published_dt` or a date attribute, with a fallback field). |
| Sorting by date shows every page that mentions a word once | **Minimum score**: drop hits below a score. Scores are not comparable between queries, so the **relative** mode first asks Solr for the best score of the same query and keeps only hits above a share of it (for example 25 percent). An absolute mode is there too. |
| A page titled exactly like the query sits below longer pages | **Phrase and exact title boosts**: `pf` (whole phrase), `pf2` (word pairs) and `ps`, plus a boost query on a keyword copy of the name (`meta_sort_name_ms` in ezfind's schema matches the whole name, case-insensitively). |
| Articles should beat blog posts and folders | **Class boosts**: a multiplier per content class. |

ezfind already offers parts of this (see "Built in first" below). The package adds what is missing: named,
reusable profiles, the half-life arithmetic, the relative cutoff, exact-match handling, a search engine plugin for
`content/search` and the explain view.

## Requirements and compatibility

| | |
|---|---|
| Exponential | 6.x (6.0.15 verified); see "Older installs" |
| PHP | 7.4 - 8.6 |
| Search | ezfind with Solr (4.x as bundled with ezfind; edismax, `recip`, `ms`, `frange`, `termfreq`) |
| PHP extensions | curl, json |

## Install

```bash
composer require se7enxweb/exp_find_relevance
```

Activate it in `settings/override/site.ini.append.php`:

```ini
[ExtensionSettings]
ActiveExtensions[]=ezfind
ActiveExtensions[]=exp_find_relevance
```

Then regenerate autoloads and clear the caches:

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-tag=ini --clear-id=template-override
```

Give the policy `exp_find_relevance/explain` to the roles that may use the explain view (administrators have it).
If you use exp_request_shield, include `rules/exp-find-relevance.rules`.

## Configure

All settings live in `settings/exp_find_relevance.ini`, documented in place. Override them in
`settings/override/exp_find_relevance.ini.append.php` or per siteaccess. A profile:

```ini
[RelevanceSettings]
ProfileList[]=news

[Profile_news]
Name=News
Description=Recent articles first among the good matches; weak matches are dropped.
HalfLifeDays=60
DecayFloor=0.1
PhraseFields[]=meta_name_t^6
ClassBoost[article]=1.5
CutoffMode=relative
CutoffValue=0.25
```

The shipped profiles are `balanced`, `news`, `reference` and `strict`.

## Use

**In a template**, with ezfind's own fetch:

```smarty
{def $search = fetch( 'ezfind', 'search', hash(
    'query', $search_text,
    'limit', 10,
    'extended_attribute_filter', array( hash( 'id', 'exp_relevance', 'params', hash( 'profile', 'news' ) ) ) ) )}
```

or with the package's shortcut, which returns the same result shape:

```smarty
{def $search = fetch( 'exp_find_relevance', 'search', hash( 'profile', 'news', 'query', $search_text, 'limit', 10 ) )}
```

`fetch( 'exp_find_relevance', 'profiles' )` lists the profiles; `fetch( 'exp_find_relevance', 'parameters',
hash( 'profile', 'news', 'text', 'solr' ) )` shows the Solr parameters a profile adds.

**In content/search**: use the plugin instead of `ezsolr` and choose the profile:

```ini
# site.ini.append.php
[SearchSettings]
SearchEngine=expFindRelevanceSolr

# exp_find_relevance.ini.append.php (per siteaccess if you like)
[SearchModule]
Profile=balanced
```

Indexing stays eZSolr's; only searches change.

**Explain view**: `/exp_find_relevance/explain` (admin). Pick a profile, type a search, and compare. The address
keeps the settings as view parameters, e.g.
`/exp_find_relevance/explain/(profile)/news/(text)/spring%20planting%20calendar/(rows)/10`.

**Command line**:

```bash
php extension/exp_find_relevance/bin/php/explain.php --list
php extension/exp_find_relevance/bin/php/explain.php --profile=news --rows=5 "spring planting calendar"
php extension/exp_find_relevance/bin/php/explain.php --profile=news --explain --format=json "rainwater harvesting"
```

The explain view and the CLI build their own base request from `[ExplainSettings]` (query fields, filters, minimum
match), so they also work against a test core where ezfind is not the active engine. Set
`[SolrSettings] SearchServerURI` to the core to ask; empty uses ezfind's `solr.ini`.

## Built in first

Before adding profiles, check what ezfind does on its own:

- `fetch( 'ezfind', 'search', hash( 'boost_functions', hash( 'functions', array( 'recip(ms(NOW/HOUR,meta_published_dt),3.16e-11,1,1)' ) ) ) )`
  adds an additive `bf`; `'mfunctions'` adds a multiplicative `boost`; `'fields'` raises field weights.
- `ezfind.ini [QueryBoost]`: `RawBoostQueries[]` (a `bq` for every search) and class/attribute boosts.
- `ezfind.ini [SearchHandler] DefaultSearchHandler` and the `ezpublish` handler in `solrconfig.xml` (qf, pf, mm).
- `'sort_by', hash( 'score', 'desc' )` versus `hash( 'published', 'desc' )`.

## Pitfalls

- A score means nothing outside its query. Use the relative cutoff unless you have measured a fixed threshold.
- The relative cutoff costs one extra small Solr request (one row, score only) per search.
- `DecayMode=add` puts the decay into `bf`, whose effect depends on the size of the text score; the default
  `multiply` does not.
- `ExactField` must be a keyword field. In ezfind's schema `meta_sort_name_ms` is one (whole name, case-insensitive);
  `attr_<identifier>_s` is a case-sensitive string (set `ExactLowercase=disabled`).
- A profile that sets `PhraseFields` replaces the handler's default `pf` (`ezf_df_text`); list it again if you want it.
- With language cores (ezfind shards) the relative cutoff asks the core in `[SolrSettings] SearchServerURI` only.

## Older installs

The code uses only ezfind's extended attribute filter interface and plain Solr parameters, so it works with older
installs whose ezfind has `ExtendedAttributeFilters` (eZ Find 2.7 and later, on eZ Publish 4.7 and 5.4 legacy).
There the class name of the search engine plugin and the autoload regeneration are the same; PHP 7.4 is the floor.

## Tests

```bash
php tests/run.php
```

No kernel, database or Solr is needed.

## License

GNU General Public License v2.0 or any later version. See [LICENSE](LICENSE).
