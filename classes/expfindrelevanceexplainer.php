<?php
/**
 * Runs one search twice, without and with a relevance profile, and returns both rankings with Solr's score
 * explanation per hit. Used by the explain view (exp_find_relevance/explain) and bin/php/explain.php.
 *
 * The base request is built from exp_find_relevance.ini [ExplainSettings] (query fields, filters), not by
 * ezfind's query builder, so it also works where ezfind is not the active search engine, for instance
 * against a test core. Keep QueryFields close to what your ezfind search handler uses.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceExplainer
{
    /** @var expFindRelevanceClient */
    protected $client;

    /**
     * @param expFindRelevanceClient|null $client
     */
    public function __construct( $client = null )
    {
        $this->client = $client ? $client : new expFindRelevanceClient();
    }

    /** @return expFindRelevanceClient */
    public function client()
    {
        return $this->client;
    }

    /**
     * The request without any profile.
     *
     * @param string $text
     * @param int $rows
     * @return array
     */
    public function baseParameters( $text, $rows )
    {
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        $qf = expFindRelevanceProfile::fieldList( $ini->hasVariable( 'ExplainSettings', 'QueryFields' ) ? $ini->variable( 'ExplainSettings', 'QueryFields' ) : array() );
        $fq = array();
        if ( $ini->hasVariable( 'ExplainSettings', 'FilterQueries' ) )
        {
            foreach ( (array)$ini->variable( 'ExplainSettings', 'FilterQueries' ) as $filter )
            {
                if ( trim( (string)$filter ) !== '' )
                {
                    $fq[] = (string)$filter;
                }
            }
        }
        $fields = array( self::uniqueKeyField(), 'score' );
        foreach ( array( 'IdField', 'NameField', 'ClassField', 'DateField', 'UrlField' ) as $key )
        {
            $field = expFindRelevanceProfile::cleanField( $ini->hasVariable( 'ExplainSettings', $key ) ? $ini->variable( 'ExplainSettings', $key ) : '' );
            if ( $field !== '' )
            {
                $fields[] = $field;
            }
        }
        $params = array(
            'q' => (string)$text,
            'defType' => 'edismax',
            'qf' => $qf !== '' ? $qf : 'ezf_df_text',
            'fq' => $fq,
            'start' => 0,
            'rows' => max( 1, min( 50, (int)$rows ) ),
            'fl' => implode( ',', array_unique( $fields ) ),
            'sort' => 'score desc',
        );
        // a minimum-should-match as ezfind's handler has it; without it edismax uses its own default
        if ( $ini->hasVariable( 'ExplainSettings', 'MinimumMatch' ) && trim( (string)$ini->variable( 'ExplainSettings', 'MinimumMatch' ) ) !== '' )
        {
            $params['mm'] = trim( (string)$ini->variable( 'ExplainSettings', 'MinimumMatch' ) );
        }
        return $params;
    }

    /**
     * @param string $text
     * @param expFindRelevanceProfile|null $profile null compares the base request with itself
     * @param int $rows
     * @return array keys: ok, error, uri, text, profile, base (rows), profiled (rows), base_params,
     *               profiled_params, report, base_total, profiled_total
     */
    public function compare( $text, $profile, $rows = 10 )
    {
        $text = trim( (string)$text );
        $result = array(
            'ok' => false, 'error' => '', 'uri' => $this->client->uri(), 'text' => $text,
            'profile' => $profile ? $profile->name() : '', 'base' => array(), 'profiled' => array(),
            'base_params' => array(), 'profiled_params' => array(), 'report' => array(),
            'base_total' => 0, 'profiled_total' => 0,
        );
        if ( $text === '' )
        {
            $result['error'] = 'Enter a search text.';
            return $result;
        }

        $base = $this->baseParameters( $text, $rows );
        $result['base_params'] = $base;
        $baseAnswer = $this->client->select( $base + array( 'debugQuery' => 'true' ) );
        if ( $baseAnswer === false )
        {
            $result['error'] = $this->client->error();
            return $result;
        }
        $result['base'] = $this->rows( $baseAnswer );
        $result['base_total'] = (int)$baseAnswer['response']['numFound'];

        $profiled = $base;
        if ( $profile )
        {
            $applier = new expFindRelevanceApplier( $this->client );
            $profiled = $applier->apply( $base, $profile, $text );
            $result['report'] = $applier->report();
        }
        $result['profiled_params'] = $profiled;
        $profiledAnswer = $this->client->select( $profiled + array( 'debugQuery' => 'true' ) );
        if ( $profiledAnswer === false )
        {
            $result['error'] = $this->client->error();
            return $result;
        }
        $result['profiled'] = $this->rows( $profiledAnswer );
        $result['profiled_total'] = (int)$profiledAnswer['response']['numFound'];

        // where each profiled hit stood before; 0 = not in the base top N
        $baseRank = array();
        foreach ( $result['base'] as $row )
        {
            $baseRank[$row['id']] = $row['rank'];
        }
        foreach ( $result['profiled'] as $i => $row )
        {
            $before = isset( $baseRank[$row['id']] ) ? $baseRank[$row['id']] : 0;
            $result['profiled'][$i]['base_rank'] = $before;
            $result['profiled'][$i]['move'] = $before ? $before - $row['rank'] : null;
        }
        $result['ok'] = true;
        return $result;
    }

    /**
     * The schema's unique key: Solr keys the score explanations by it. ezfind's schema uses meta_guid_ms.
     *
     * @return string
     */
    public static function uniqueKeyField()
    {
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        $field = expFindRelevanceProfile::cleanField( $ini->hasVariable( 'ExplainSettings', 'UniqueKeyField' ) ? $ini->variable( 'ExplainSettings', 'UniqueKeyField' ) : '' );
        return $field !== '' ? $field : 'meta_guid_ms';
    }

    /**
     * @param array $answer
     * @return array
     */
    protected function rows( array $answer )
    {
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        $map = array();
        foreach ( array( 'IdField' => 'object_id', 'NameField' => 'name', 'ClassField' => 'class', 'DateField' => 'published', 'UrlField' => 'url' ) as $key => $out )
        {
            $map[$out] = expFindRelevanceProfile::cleanField( $ini->hasVariable( 'ExplainSettings', $key ) ? $ini->variable( 'ExplainSettings', $key ) : '' );
        }
        $explain = isset( $answer['debug']['explain'] ) && is_array( $answer['debug']['explain'] ) ? $answer['debug']['explain'] : array();
        $rows = array();
        $rank = 0;
        foreach ( $answer['response']['docs'] as $doc )
        {
            $rank++;
            $key = self::uniqueKeyField();
            $id = isset( $doc[$key] ) ? ( is_array( $doc[$key] ) ? (string)reset( $doc[$key] ) : (string)$doc[$key] ) : (string)$rank;
            $row = array( 'rank' => $rank, 'id' => $id, 'score' => isset( $doc['score'] ) ? (float)$doc['score'] : 0.0 );
            foreach ( $map as $out => $field )
            {
                $value = ( $field !== '' && isset( $doc[$field] ) ) ? $doc[$field] : '';
                $row[$out] = is_array( $value ) ? (string)reset( $value ) : (string)$value;
            }
            $row['day'] = substr( $row['published'], 0, 10 );
            $row['explain'] = isset( $explain[$id] ) ? trim( (string)$explain[$id] ) : '';
            $rows[] = $row;
        }
        return $rows;
    }
}
