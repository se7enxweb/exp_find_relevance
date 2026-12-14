<?php
/**
 * Fetch functions of exp_find_relevance (see modules/exp_find_relevance/function_definition.php).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceFunctionCollection
{
    /**
     * @return array
     */
    public static function profiles()
    {
        $list = array();
        foreach ( expFindRelevanceProfile::names() as $name )
        {
            $profile = expFindRelevanceProfile::fetch( $name );
            $list[] = array(
                'name' => $name,
                'title' => $profile->title(),
                'description' => $profile->description(),
                'cutoff_mode' => $profile->cutoffMode(),
            );
        }
        return array( 'result' => $list );
    }

    /**
     * @param string $profileName
     * @param string $text
     * @return array
     */
    public static function parameters( $profileName, $text = '' )
    {
        $profile = expFindRelevanceProfile::fetch( $profileName );
        if ( !$profile )
        {
            return array( 'error' => array( 'error_type' => 'kernel', 'error_code' => eZError::KERNEL_NOT_FOUND ) );
        }
        return array( 'result' => $profile->parameters( $text ) );
    }

    /**
     * An ezfind search (the active search engine) with the profile added as the exp_relevance filter.
     * The answer has the shape of fetch( 'ezfind', 'search' ): SearchResult, SearchCount, SearchExtras.
     *
     * @return array
     */
    public static function search( $profileName, $query, $offset = 0, $limit = 10, $subtreeArray = array(),
                                   $classID = array(), $sortBy = array(), $filter = array() )
    {
        $engine = eZSearch::getEngine();
        if ( !$engine instanceof eZSolr )
        {
            eZDebug::writeWarning( 'fetch( exp_find_relevance, search ) needs ezfind as the search engine', __METHOD__ );
            return array( 'result' => array( 'SearchResult' => array(), 'SearchCount' => 0, 'StopWordArray' => array(), 'SearchExtras' => null ) );
        }
        $params = array(
            'SearchOffset' => max( 0, (int)$offset ),
            'SearchLimit' => max( 1, (int)$limit ),
            'SearchSubTreeArray' => (array)$subtreeArray,
            'SearchContentClassID' => $classID ? (array)$classID : null,
            'SortBy' => (array)$sortBy,
            'Filter' => (array)$filter,
            'RelevanceProfile' => (string)$profileName,
        );
        $params = expFindRelevanceSolr::withProfile( $params, $query );
        unset( $params['RelevanceProfile'] );
        return array( 'result' => $engine->search( (string)$query, $params ) );
    }
}
