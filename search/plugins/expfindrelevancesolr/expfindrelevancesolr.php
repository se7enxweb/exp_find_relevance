<?php
/**
 * Search engine plugin: ezfind's eZSolr with a relevance profile applied to every search that does not
 * choose one itself, including the content/search module.
 *
 * Use it instead of ezsolr in site.ini (only where ezfind is active):
 *
 *   [SearchSettings]
 *   SearchEngine=expFindRelevanceSolr
 *
 * The profile comes from the search parameters ('RelevanceProfile'), else exp_find_relevance.ini
 * [SearchModule] Profile (set it per siteaccess for a different default). Indexing is eZSolr's, unchanged.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceSolr extends eZSolr
{
    /**
     * @param string $searchText
     * @param array $params
     * @param array $searchTypes
     * @return array
     */
    function search( $searchText, $params = array(), $searchTypes = array() )
    {
        $params = self::withProfile( $params, $searchText );
        return parent::search( $searchText, $params, $searchTypes );
    }

    /**
     * Adds the exp_relevance extended attribute filter to search parameters, unless they already carry one
     * or no profile applies.
     *
     * @param array $params
     * @param string $searchText
     * @return array
     */
    public static function withProfile( array $params, $searchText = '' )
    {
        if ( isset( $params['RelevanceProfile'] ) )
        {
            $name = (string)$params['RelevanceProfile'];
        }
        else
        {
            $ini = eZINI::instance( 'exp_find_relevance.ini' );
            $name = $ini->hasVariable( 'SearchModule', 'Profile' ) ? trim( (string)$ini->variable( 'SearchModule', 'Profile' ) ) : '';
        }
        if ( $name === '' || $name === 'none' )
        {
            return $params;
        }

        $filters = isset( $params['ExtendedAttributeFilter'] ) ? $params['ExtendedAttributeFilter'] : array();
        if ( isset( $filters['id'] ) )
        {
            $filters = array( $filters );
        }
        foreach ( $filters as $filter )
        {
            if ( isset( $filter['id'] ) && $filter['id'] === 'exp_relevance' )
            {
                return $params;
            }
        }
        $filters[] = array( 'id' => 'exp_relevance', 'params' => array( 'profile' => $name, 'text' => (string)$searchText ) );
        $params['ExtendedAttributeFilter'] = $filters;
        return $params;
    }
}
