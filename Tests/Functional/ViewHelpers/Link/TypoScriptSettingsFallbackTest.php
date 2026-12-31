<?php

declare(strict_types=1);

/*
 * This file is part of the package t3g/blog.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3G\AgencyPack\Blog\Tests\Functional\ViewHelpers\Link;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use T3G\AgencyPack\Blog\Constants;
use T3G\AgencyPack\Blog\Tests\Functional\SiteBasedTestCase;
use TYPO3\CMS\Core\Database\ConnectionPool;

final class TypoScriptSettingsFallbackTest extends SiteBasedTestCase
{
    private const CONDITION_TARGET_PAGE_UID = 10;

    #[Test]
    #[DataProvider('renderDataProvider')]
    public function linkUsesPageUidFromTypoScriptConditionWithoutBlogSiteSet(string $template, string $expected): void
    {
        $this->createTestSiteWithoutBlogSiteSet();
        $this->configureBlogByTypoScript();
        $this->createRecords();
        $instructions = [
            ['type' => 'author', 'uid' => 100, 'as' => 'author'],
            ['type' => 'category', 'uid' => 100, 'as' => 'category'],
            ['type' => 'tag', 'uid' => 100, 'as' => 'tag'],
        ];

        $result = $this->renderFluidTemplateInTestSite($template, $instructions);

        self::assertSame($expected, $result);
    }

    public static function renderDataProvider(): array
    {
        return [
            'archive' => [
                '<blogvh:link.archive year="2023" />',
                '<a href="/condition-target/archive/2023">2023</a>',
            ],
            'author' => [
                '<blogvh:link.author author="{test.author}" />',
                '<a href="/condition-target/author/typo3-inc-team">TYPO3 Inc Team</a>',
            ],
            'category' => [
                '<blogvh:link.category category="{test.category}" />',
                '<a href="/condition-target/category/blog">Blog</a>',
            ],
            'tag' => [
                '<blogvh:link.tag tag="{test.tag}" />',
                '<a href="/condition-target/tag/typo3">TYPO3</a>',
            ],
        ];
    }

    /**
     * Sets the target pages by constants, as installations without the blog
     * site sets do, and overrides them in a condition on the rendered page.
     */
    private function configureBlogByTypoScript(): void
    {
        $connectionPool = new ConnectionPool();
        $connectionPool->getConnectionForTable('pages')->insert(
            'pages',
            [
                'uid' => self::CONDITION_TARGET_PAGE_UID,
                'pid' => self::ROOT_UID,
                'doktype' => 1,
                'title' => 'Condition Target',
                'slug' => '/condition-target',
            ]
        );
        $connectionPool->getConnectionForTable('sys_template')->update(
            'sys_template',
            [
                'constants' => implode("\n", [
                    'plugin.tx_blog.settings {',
                    '    categoryUid = 3',
                    '    tagUid = 4',
                    '    authorUid = 5',
                    '    archiveUid = 6',
                    '    storagePid = ' . self::STORAGE_UID,
                    '}',
                ]),
                'config' => implode("\n", [
                    '@import "EXT:blog/Configuration/TypoScript/Static/setup.typoscript"',
                    '[page["uid"] == ' . self::TEMPLATE_PAGE_UID . ']',
                    '    plugin.tx_blog.settings {',
                    '        categoryUid = ' . self::CONDITION_TARGET_PAGE_UID,
                    '        tagUid = ' . self::CONDITION_TARGET_PAGE_UID,
                    '        authorUid = ' . self::CONDITION_TARGET_PAGE_UID,
                    '        archiveUid = ' . self::CONDITION_TARGET_PAGE_UID,
                    '    }',
                    '[end]',
                ]),
            ],
            ['uid' => 1]
        );
    }

    private function createRecords(): void
    {
        $connectionPool = new ConnectionPool();
        // The archive route maps only years that have a blog post.
        $connectionPool->getConnectionForTable('pages')->insert(
            'pages',
            [
                'uid' => 100,
                'pid' => self::STORAGE_UID,
                'doktype' => Constants::DOKTYPE_BLOG_POST,
                'crdate_year' => 2023,
                'title' => 'First blog post',
                'slug' => '/first-blog-post',
            ]
        );
        $connectionPool->getConnectionForTable('tx_blog_domain_model_author')->insert(
            'tx_blog_domain_model_author',
            [
                'uid' => 100,
                'pid' => self::STORAGE_UID,
                'name' => 'TYPO3 Inc Team',
                'slug' => 'typo3-inc-team',
            ]
        );
        $connectionPool->getConnectionForTable('sys_category')->insert(
            'sys_category',
            [
                'uid' => 100,
                'pid' => self::STORAGE_UID,
                'record_type' => Constants::CATEGORY_TYPE_BLOG,
                'title' => 'Blog',
                'slug' => 'blog',
            ]
        );
        $connectionPool->getConnectionForTable('tx_blog_domain_model_tag')->insert(
            'tx_blog_domain_model_tag',
            [
                'uid' => 100,
                'pid' => self::STORAGE_UID,
                'title' => 'TYPO3',
                'slug' => 'typo3',
            ]
        );
    }
}
