<?php
/**
 * A small read-only Solr client: POSTs a select request and returns the JSON answer as an array.
 *
 * It does not depend on ezfind being active, so the explain view and the CLI also work against a test core.
 * The core is, in this order: the URI given to the constructor, exp_find_relevance.ini [SolrSettings]
 * SearchServerURI, solr.ini [SolrBase] SearchServerURI (ezfind's own setting), http://localhost:8983/solr.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceClient
{
    /** @var string */
    protected $uri;

    /** @var int seconds */
    protected $connectTimeout = 3;

    /** @var int seconds */
    protected $timeout = 10;

    /** @var string the last error, '' after a good answer */
    protected $error = '';

    /**
     * @param string|false $uri the core URI, e.g. http://localhost:8983/solr/collection1
     */
    public function __construct( $uri = false )
    {
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        if ( $ini->hasVariable( 'SolrSettings', 'ConnectionTimeout' ) )
        {
            $this->connectTimeout = max( 1, (int)$ini->variable( 'SolrSettings', 'ConnectionTimeout' ) );
        }
        if ( $ini->hasVariable( 'SolrSettings', 'ProcessTimeout' ) )
        {
            $this->timeout = max( 1, (int)$ini->variable( 'SolrSettings', 'ProcessTimeout' ) );
        }
        $this->uri = $uri !== false ? (string)$uri : self::configuredURI();
    }

    /**
     * @return string
     */
    public static function configuredURI()
    {
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        $uri = $ini->hasVariable( 'SolrSettings', 'SearchServerURI' ) ? trim( (string)$ini->variable( 'SolrSettings', 'SearchServerURI' ) ) : '';
        if ( $uri === '' && in_array( 'ezfind', eZExtension::activeExtensions(), true ) )
        {
            $solrIni = eZINI::instance( 'solr.ini' );
            if ( $solrIni->hasVariable( 'SolrBase', 'SearchServerURI' ) )
            {
                $uri = trim( (string)$solrIni->variable( 'SolrBase', 'SearchServerURI' ) );
            }
        }
        return $uri !== '' ? rtrim( $uri, '/' ) : 'http://localhost:8983/solr';
    }

    /** @return string */
    public function uri()
    {
        return $this->uri;
    }

    /** @return string */
    public function error()
    {
        return $this->error;
    }

    /**
     * Runs a select request. Array values become repeated parameters (fq, bf, boost ...).
     *
     * @param array $params
     * @return array|false the decoded answer, false on any failure (see error())
     */
    public function select( array $params )
    {
        $params['wt'] = 'json';
        unset( $params['version'], $params['indent'] );
        $body = self::buildQueryString( $params );
        $answer = $this->post( $this->uri . '/select', $body );
        if ( $answer === false )
        {
            return false;
        }
        $data = json_decode( $answer, true );
        if ( !is_array( $data ) )
        {
            $this->error = 'Solr did not answer with JSON';
            return false;
        }
        if ( isset( $data['error']['msg'] ) )
        {
            $this->error = (string)$data['error']['msg'];
            return false;
        }
        $this->error = '';
        return $data;
    }

    /**
     * @param array $params
     * @return string
     */
    public static function buildQueryString( array $params )
    {
        $parts = array();
        foreach ( $params as $name => $value )
        {
            foreach ( is_array( $value ) ? $value : array( $value ) as $item )
            {
                if ( $item === null || is_array( $item ) )
                {
                    continue;
                }
                if ( is_bool( $item ) )
                {
                    $item = $item ? 'true' : 'false';
                }
                $parts[] = rawurlencode( (string)$name ) . '=' . rawurlencode( (string)$item );
            }
        }
        return implode( '&', $parts );
    }

    /**
     * @param string $url
     * @param string $body
     * @return string|false
     */
    protected function post( $url, $body )
    {
        if ( !function_exists( 'curl_init' ) )
        {
            $this->error = 'the PHP curl extension is missing';
            return false;
        }
        $ch = curl_init();
        curl_setopt( $ch, CURLOPT_URL, $url );
        curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
        curl_setopt( $ch, CURLOPT_POST, true );
        curl_setopt( $ch, CURLOPT_POSTFIELDS, $body );
        curl_setopt( $ch, CURLOPT_HTTPHEADER, array( 'Content-Type: application/x-www-form-urlencoded; charset=UTF-8' ) );
        curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, $this->connectTimeout );
        curl_setopt( $ch, CURLOPT_TIMEOUT, $this->timeout );
        $data = curl_exec( $ch );
        $status = (int)curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        $errno = curl_errno( $ch );
        $error = curl_error( $ch );
        curl_close( $ch );
        if ( $errno )
        {
            $this->error = 'no answer from Solr: ' . $error;
            return false;
        }
        if ( $status >= 400 )
        {
            // Solr explains a bad request in the body; keep the message, not the whole stack trace
            $decoded = json_decode( (string)$data, true );
            $this->error = 'Solr answered HTTP ' . $status . ( isset( $decoded['error']['msg'] ) ? ': ' . $decoded['error']['msg'] : '' );
            return false;
        }
        return (string)$data;
    }
}
