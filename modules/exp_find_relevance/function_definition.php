<?php
/**
 * Template fetch functions of exp_find_relevance.
 *
 *   fetch( 'exp_find_relevance', 'profiles' )                       the configured profiles
 *   fetch( 'exp_find_relevance', 'parameters', hash( 'profile', 'news', 'text', 'solr' ) )
 *                                                                    the Solr parameters a profile adds
 *   fetch( 'exp_find_relevance', 'search', hash( 'profile', 'news', 'query', $text, ... ) )
 *                                                                    an ezfind search with the profile applied
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */
$FunctionList = array();

$FunctionList['profiles'] = array(
    'name' => 'profiles',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expFindRelevanceFunctionCollection', 'method' => 'profiles' ),
    'parameter_type' => 'standard',
    'parameters' => array(),
);

$FunctionList['parameters'] = array(
    'name' => 'parameters',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expFindRelevanceFunctionCollection', 'method' => 'parameters' ),
    'parameter_type' => 'standard',
    'parameters' => array(
        array( 'name' => 'profile', 'type' => 'string', 'required' => true ),
        array( 'name' => 'text', 'type' => 'string', 'required' => false, 'default' => '' ),
    ),
);

$FunctionList['search'] = array(
    'name' => 'search',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expFindRelevanceFunctionCollection', 'method' => 'search' ),
    'parameter_type' => 'standard',
    'parameters' => array(
        array( 'name' => 'profile', 'type' => 'string', 'required' => true ),
        array( 'name' => 'query', 'type' => 'string', 'required' => true ),
        array( 'name' => 'offset', 'type' => 'integer', 'required' => false, 'default' => 0 ),
        array( 'name' => 'limit', 'type' => 'integer', 'required' => false, 'default' => 10 ),
        array( 'name' => 'subtree_array', 'type' => 'array', 'required' => false, 'default' => array() ),
        array( 'name' => 'class_id', 'type' => 'array', 'required' => false, 'default' => array() ),
        array( 'name' => 'sort_by', 'type' => 'array', 'required' => false, 'default' => array() ),
        array( 'name' => 'filter', 'type' => 'array', 'required' => false, 'default' => array() ),
    ),
);
