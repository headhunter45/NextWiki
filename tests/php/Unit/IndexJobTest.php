<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\BackgroundJob\RunIndexJob;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\IndexJobService;
use OCA\NextWiki\Service\IndexService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A new wiki is indexed a chunk at a time, in the background or while the
 * wiki is open, instead of in the request that creates it.
 */
class IndexJobTest extends TestCase {
	private IndexService&MockObject $index;
	private IJobList&MockObject $jobList;
	/** @var array<string, string> */
	private array $config = [];
	/** @var list<list<string>> */
	private array $indexed = [];

	private function service(int $pages): IndexJobService {
		$paths = array_map(fn (int $i) => sprintf('page%04d.md', $i), range(1, $pages));
		$this->index = $this->createMock(IndexService::class);
		$this->index->method('markdownPaths')->willReturn($paths);
		$this->index->method('indexPaths')->willReturnCallback(function ($wiki, array $chunk) {
			$this->indexed[] = $chunk;
			return count($chunk);
		});
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn ($app, $key, $default = '') => $this->config[$key] ?? $default);
		$appConfig->method('setValueString')->willReturnCallback(function ($app, $key, $value) {
			$this->config[$key] = $value;
			return true;
		});
		$wikis = $this->createMock(WikiService::class);
		$wikis->method('get')->willReturn($this->wiki());
		$this->jobList = $this->createMock(IJobList::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);
		return new IndexJobService($this->index, $wikis, $appConfig, $this->jobList, $time, $this->createMock(LoggerInterface::class));
	}

	private function wiki(): Wiki {
		$wiki = new Wiki();
		$wiki->setId(3);
		return $wiki;
	}

	public function testStartQueuesABackgroundJobAndIndexesTheFirstChunk(): void {
		$service = $this->service(250);
		$this->jobList->expects($this->once())->method('add')->with(RunIndexJob::class, ['wikiId' => 3]);
		$state = $service->start($this->wiki());
		$this->assertSame([IndexJobService::RUNNING, 100, 250, null], [$state['state'], $state['done'], $state['total'], $state['leaseUntil']]);
		$this->assertSame('page0001.md', $this->indexed[0][0]);
	}

	public function testRunsToTheEndAndReconcilesOnce(): void {
		$service = $this->service(250);
		$this->index->expects($this->once())->method('reconcile');
		$service->start($this->wiki());
		$this->assertTrue($service->runToEnd(3));
		$state = $service->status($this->wiki());
		$this->assertSame([IndexJobService::DONE, 250, 250], [$state['state'] ?? null, $state['done'] ?? null, $state['total'] ?? null]);
		$this->assertCount(3, $this->indexed);
	}

	public function testASmallWikiIsDoneInTheFirstStep(): void {
		$service = $this->service(40);
		$state = $service->start($this->wiki());
		$this->assertSame(IndexJobService::DONE, $state['state']);
	}

	public function testLeavesAWikiAnotherWorkerHolds(): void {
		$service = $this->service(250);
		$service->start($this->wiki());
		$held = json_decode($this->config['index_job_3'], true);
		$held['leaseUntil'] = 2000;
		$this->config['index_job_3'] = json_encode($held);
		$state = $service->step($this->wiki());
		$this->assertSame(100, $state['done'] ?? null);
		$this->assertCount(1, $this->indexed);
		$this->assertFalse($service->runToEnd(3));
	}

	public function testAFailureStopsIndexingWithTheError(): void {
		$service = $this->service(250);
		$this->index->method('reconcile')->willThrowException(new \RuntimeException('disk full'));
		$service->start($this->wiki());
		$service->runToEnd(3);
		$state = $service->status($this->wiki());
		$this->assertSame([IndexJobService::FAILED, 'disk full'], [$state['state'] ?? null, $state['error'] ?? null]);
	}
}
