<?php
declare(strict_types = 1);

/*
 * This file is part of the package t3g/blog.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3G\AgencyPack\Blog\Hooks;

use T3G\AgencyPack\Blog\Constants;
use T3G\AgencyPack\Blog\Service\CacheService;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Class DataHandlerHook
 */
class DataHandlerHook
{
    private const TABLE_PAGES = 'pages';
    private const TABLE_CATEGORIES = 'sys_category';
    private const TABLE_AUTHORS = 'tx_blog_domain_model_author';
    private const TABLE_COMMENTS = 'tx_blog_domain_model_comment';
    private const TABLE_TAGS = 'tx_blog_domain_model_tag';

    /**
     * Cache tag prefixes of the post lists, keyed by the pages field holding the relation
     */
    private const POST_LIST_CACHE_TAG_PREFIXES = [
        'categories' => Constants::CACHE_TAG_PREFIX_CATEGORY_POSTS,
        'tags' => Constants::CACHE_TAG_PREFIX_TAG_POSTS,
        'authors' => Constants::CACHE_TAG_PREFIX_AUTHOR_POSTS,
    ];

    /**
     * @var array<string, true>
     */
    private array $postListCacheTags = [];

    /**
     * @var array<int, true>
     */
    private array $savedPageUids = [];

    /**
     * Remembers the post lists a post belongs to before it is saved,
     * so lists it is removed from are flushed as well.
     *
     * @param string|int $id
     */
    public function processDatamap_preProcessFieldArray(array $incomingFieldArray, string $table, $id, DataHandler $dataHandler): void
    {
        if ($table === self::TABLE_PAGES && MathUtility::canBeInterpretedAsInteger($id)) {
            $this->collectPostListCacheTags((int)$id);
        }
    }

    /**
     * @param string|int $id
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, $id, array $fieldValues, DataHandler $dataHandler): void
    {
        if ($table === self::TABLE_PAGES) {
            if (!MathUtility::canBeInterpretedAsInteger($id)) {
                $id = $dataHandler->substNEWwithIDs[(string)$id];
            }
            $this->savedPageUids[(int)$id] = true;

            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
                ->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();
            $publishDate = $queryBuilder
                ->select('publish_date')
                ->from($table)
                ->where($queryBuilder->expr()->eq('uid', (int)$id))
                ->executeQuery()
                ->fetchOne();
            if ($publishDate !== false) {
                $timestamp = (int) ($publishDate !== 0 ? $publishDate : time());
                $queryBuilder
                    ->update($table)
                    ->set('publish_date', $timestamp)
                    ->set('crdate_month', date('n', (int)$timestamp))
                    ->set('crdate_year', date('Y', (int)$timestamp))
                    ->where($queryBuilder->expr()->eq('uid', (int)$id))
                    ->executeStatement();
            }
        }

        // Clear caches if required
        switch ($table) {
            case self::TABLE_PAGES:
                GeneralUtility::makeInstance(CacheService::class)
                    ->flushCacheByTag(Constants::CACHE_TAG_PREFIX_POST . $id);
                break;
            case self::TABLE_CATEGORIES:
                GeneralUtility::makeInstance(CacheService::class)
                    ->flushCacheByTags([Constants::CACHE_TAG_PREFIX_CATEGORY . $id, Constants::CACHE_TAG_PREFIX_CATEGORY_POSTS . $id]);
                break;
            case self::TABLE_AUTHORS:
                GeneralUtility::makeInstance(CacheService::class)
                    ->flushCacheByTags([Constants::CACHE_TAG_PREFIX_AUTHOR . $id, Constants::CACHE_TAG_PREFIX_AUTHOR_POSTS . $id]);
                break;
            case self::TABLE_COMMENTS:
                GeneralUtility::makeInstance(CacheService::class)
                    ->flushCacheByTag(Constants::CACHE_TAG_PREFIX_COMMENT . $id);
                break;
            case self::TABLE_TAGS:
                GeneralUtility::makeInstance(CacheService::class)
                    ->flushCacheByTag(Constants::CACHE_TAG_PREFIX_TAG . $id);
                break;
            default:
        }
    }

    /**
     * Relations of new records are only stored after all records are processed,
     * so the post lists are flushed here instead of in processDatamap_afterDatabaseOperations().
     */
    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        foreach (array_keys($this->savedPageUids) as $pageUid) {
            $this->collectPostListCacheTags($pageUid);
        }
        $this->savedPageUids = [];
        $this->flushPostListCacheTags();
    }

    /**
     * @param string|int $id
     */
    public function processCmdmap_preProcess(string $command, string $table, $id): void
    {
        if ($table === self::TABLE_PAGES && in_array($command, ['delete', 'undelete'], true)) {
            $this->collectPostListCacheTags((int)$id);
        }
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $this->flushPostListCacheTags();
    }

    private function collectPostListCacheTags(int $pageUid): void
    {
        $page = BackendUtility::getRecord(self::TABLE_PAGES, $pageUid, 'doktype', '', false);
        if ((int)($page['doktype'] ?? 0) !== Constants::DOKTYPE_BLOG_POST) {
            return;
        }
        foreach (self::POST_LIST_CACHE_TAG_PREFIXES as $field => $cacheTagPrefix) {
            foreach ($this->getRelatedUids($pageUid, $field) as $relatedUid) {
                $this->postListCacheTags[$cacheTagPrefix . $relatedUid] = true;
            }
        }
    }

    /**
     * @return int[]
     */
    private function getRelatedUids(int $pageUid, string $field): array
    {
        $fieldConfiguration = $GLOBALS['TCA'][self::TABLE_PAGES]['columns'][$field]['config'];
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);
        $relationHandler->start(
            '',
            $fieldConfiguration['foreign_table'],
            $fieldConfiguration['MM'],
            $pageUid,
            self::TABLE_PAGES,
            $fieldConfiguration
        );
        return array_map(intval(...), $relationHandler->getValueArray());
    }

    private function flushPostListCacheTags(): void
    {
        if ($this->postListCacheTags === []) {
            return;
        }
        GeneralUtility::makeInstance(CacheService::class)
            ->flushCacheByTags(array_keys($this->postListCacheTags));
        $this->postListCacheTags = [];
    }
}
