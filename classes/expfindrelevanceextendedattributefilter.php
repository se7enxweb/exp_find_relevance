<?php
/**
 * ezfind extended attribute filter "exp_relevance": applies a named relevance profile to a search.
 *
 * Registered in settings/ezfind.ini.append.php (FiltersList[exp_relevance]). In a template:
 *
 *   fetch( 'ezfind', 'search', hash( 'query', $text,
 *       'extended_attribute_filter', array( hash( 'id', 'exp_relevance', 'params', hash( 'profile', 'news' ) ) ) ) )
 *
 * An unknown profile name leaves the search unchanged and writes a warning to the debug output.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceExtendedAttributeFilter implements eZFindExtendedAttributeFilterInterface
{
    /**
     * @param array $queryParams the request ezfind built
     * @param array $filterParams 'profile' => name; optional 'text' => the plain search text for the exact match
     * @return array
     */
    public function filterQueryParams( array $queryParams, array $filterParams )
    {
        $name = isset( $filterParams['profile'] ) ? (string)$filterParams['profile'] : '';
        $profile = expFindRelevanceProfile::fetch( $name );
        if ( !$profile )
        {
            eZDebug::writeWarning( "Unknown relevance profile '$name'; the search runs without it", __METHOD__ );
            return $queryParams;
        }
        $text = isset( $filterParams['text'] ) ? (string)$filterParams['text'] : null;
        if ( $text === null && isset( $queryParams['q'] ) )
        {
            // ezfind escapes the text for Solr; the exact match wants the words, not the backslashes
            $text = stripslashes( (string)$queryParams['q'] );
        }
        $applier = new expFindRelevanceApplier();
        return $applier->apply( $queryParams, $profile, $text );
    }
}
