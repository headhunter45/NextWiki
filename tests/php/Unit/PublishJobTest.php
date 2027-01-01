<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\BackgroundJob\RunPublishJob;
use OCA\NextWiki\Db\PublishJob;
use OCA\NextWiki\Db\PublishJobMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\PublishJobService;
use OCA\NextWiki\Service\PublishService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Small publishes happen at once; large ones become a publish job that runs
 * a chunk at a time, in the background or while the page is open.
 */
class PublishJobTest extends TestCase {
	private PublishJobMapper&MockObject $mapper;
	private PublishService&MockObject $publisher;
	private IJobList&MockObject $jobList;
	private ?PublishJob $stored = null;
	private bool $claimable = true;
	/** @var list<PublishJob> */
	private array $active = [];

	private function service(): PublishJobService {
		$this->mapper = $this->createMock(PublishJobMapper::class);
		$this->mapper->method('insert')->willReturnCallback(function (PublishJob $job) {
			$job->setId(7);
			$this->stored = $job;
			return $job;
		});
		$this->mapper->method('find')->willReturnCallback(fn () => $this->stored);
		$this->mapper->method('update')->willReturnCallback(function (PublishJob $job) {
			$this->stored = $job;
			return $job;
		});
		$this->mapper->method('claim')->willReturnCallback(fn () => $this->claimable);
		$this->mapper->method('findActive')->willReturnCallback(fn () => $this->active);

		$this->publisher = $this->createMock(PublishService::class);
		$wikis = $this->createMock(WikiService::class);
		$wikis->method('get')->willReturn($this->wiki());
		$this->jobList = $this->createMock(IJobList::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);
		return new PublishJobService($this->mapper, $this->publisher, $wikis, $this->jobList, $time, $this->createMock(LoggerInterface::class));
	}

	private function wiki(): Wiki {
		$wiki = new Wiki();
		$wiki->setId(1);
		return $wiki;
	}

	public function testSmallBatchesPublishAtOnce(): void {
		$service = $this->service();
		$this->publisher->expects($this->once())->method('publishMany')->with($this->anything(), [1, 2, 3])->willReturn([1, 2, 3]);
		$this->mapper->expects($this->never())->method('insert');
		$this->assertSame(['published' => 3, 'pageIds' => [1, 2, 3], 'skipped' => 0], $service->start($this->wiki(), [1, 2, 3], null, 'tom'));
	}

	public function testLargeBatchesStartAJobAndPublishTheFirstChunk(): void {
		$service = $this->service();
		$this->jobList->expects($this->once())->method('add')->with(RunPublishJob::class, ['jobId' => 7]);
		$this->publisher->expects($this->once())->method('publishMany')
			->with($this->anything(), range(1, 100), 'Import', 'tom')
			->willReturn(range(1, 100));

		$result = $service->start($this->wiki(), range(1, 350), 'Import', 'tom');

		$job = $result['job'] ?? null;
		$this->assertInstanceOf(PublishJob::class, $job);
		$this->assertSame(PublishJob::RUNNING, $job->getState());
		$this->assertSame([350, 100, 100], [$job->getTotal(), $job->getDone(), $job->getPublished()]);
		$this->assertNull($job->getLeaseUntil());
		$this->assertCount(250, $job->jsonSerialize()['pageIds']);
	}

	public function testRunsToTheEndInChunks(): void {
		$service = $this->service();
		$this->publisher->method('publishMany')->willReturnCallback(fn ($wiki, array $ids) => $ids);
		$service->start($this->wiki(), range(1, 350), null, 'tom');
		$this->assertTrue($service->runToEnd(7));
		$this->assertSame(PublishJob::DONE, $this->stored?->getState());
		$this->assertSame(350, $this->stored?->getPublished());
	}

	public function testLeavesAJobAnotherWorkerHolds(): void {
		$service = $this->service();
		$this->publisher->method('publishMany')->willReturnCallback(fn ($wiki, array $ids) => $ids);
		$service->start($this->wiki(), range(1, 350), null, 'tom');
		$this->claimable = false;
		$job = $service->step($this->stored);
		$this->assertSame(100, $job->getDone());
		$this->assertFalse($service->runToEnd(7));
	}

	public function testAFailedChunkStopsTheJobWithTheError(): void {
		$service = $this->service();
		$calls = 0;
		$this->publisher->method('publishMany')->willReturnCallback(function ($wiki, array $ids) use (&$calls) {
			if (++$calls === 2) {
				throw new \RuntimeException('disk full');
			}
			return $ids;
		});
		$service->start($this->wiki(), range(1, 350), null, 'tom');
		$job = $service->step($this->stored);
		$this->assertSame(PublishJob::FAILED, $job->getState());
		$this->assertSame('disk full', $job->getError());
		$this->assertSame(100, $job->getDone());
		$this->assertNull($job->getLeaseUntil());
	}

	public function testLeavesOutPagesAlreadyBeingPublished(): void {
		$service = $this->service();
		$running = new PublishJob();
		$running->setPageIdList([1, 2, 3, 4]);
		$running->setDone(2);
		$running->setState(PublishJob::RUNNING);
		$this->active = [$running];
		$this->publisher->expects($this->once())->method('publishMany')->with($this->anything(), [1, 2, 5])->willReturn([1, 2, 5]);
		$service->start($this->wiki(), [1, 2, 3, 4, 5], null, 'tom');
	}
}
