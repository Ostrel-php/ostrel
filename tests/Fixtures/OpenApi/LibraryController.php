<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\OpenApi;

use Ostrel\Attribute\ApiDoc;
use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;
use Ostrel\Attribute\Patch;
use Ostrel\Attribute\Post;
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Ostrel\Tests\Fixtures\Error\MappedProblem;
use Ostrel\Tests\Fixtures\Error\OutOfStock;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Validator\Constraints\File;

#[ApiDoc(tags: ['Library'])]
final class LibraryController
{
    /**
     * List the books.
     *
     * Filtered by author, tags and price.
     *
     * @return Page<LibraryBook>
     */
    #[GetList('/library/books', name: 'library_books', itemsPerPage: 20, sortable: ['title', 'year'], defaultSort: '-year')]
    public function list(Pagination $pagination, Sort $sort, #[MapFilter] ?LibraryFilter $filter = null): Page
    {
        return Page::fromArray([], $pagination);
    }

    /**
     * Show a book.
     *
     * @param int $id Identifier of the book
     */
    #[Get('/library/books/{id}', name: 'library_book', requirements: ['id' => '\d+'])]
    #[ApiDoc(problems: [OutOfStock::class, MappedProblem::class])]
    public function show(int $id): LibraryBook
    {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }

    #[Post('/library/books', name: 'library_book_create', status: 201)]
    public function create(#[MapRequestPayload] NewLibraryBook $book): LibraryBook
    {
        return new LibraryBook($book->title, $book->year, $book->format);
    }

    #[Patch('/library/books/{id}', name: 'library_book_update', requirements: ['id' => '\d+'])]
    public function update(int $id, #[MapRequestPayload] NewLibraryBook $book): LibraryBook
    {
        return new LibraryBook($book->title, $book->year, $book->format);
    }

    #[Patch('/library/prices/{id}', name: 'library_price_update', requirements: ['id' => '\d+'])]
    public function updatePrice(int $id, #[MapRequestPayload] LibraryPrice $price): void
    {
    }

    /**
     * @deprecated use the DTO route instead
     */
    #[Delete('/library/books/{slug}', name: 'library_book_delete')]
    public function delete(string $slug): void
    {
    }

    #[Get('/library/cover', name: 'library_cover', format: 'json')]
    public function cover(): Response
    {
        return new Response();
    }

    #[Get('/library/summary', name: 'library_summary')]
    #[Serialize(map: LibraryBookSummary::class)]
    public function summary(): ?LibraryBook
    {
        return random_int(0, 1) ? new LibraryBook('Dune', 1965, LibraryFormat::Paperback) : null;
    }

    /**
     * @param list<UploadedFile> $pages
     */
    #[Post('/library/books/{id}/cover', name: 'library_cover_upload', status: 201)]
    #[ApiDoc(problems: [UnauthorizedHttpException::class, MethodNotAllowedHttpException::class])]
    public function uploadCover(
        int $id,
        #[MapUploadedFile(new File(mimeTypes: ['image/png', 'image/jpeg']))] UploadedFile $cover,
        #[MapUploadedFile(name: 'scans')] array $pages = [],
    ): LibraryBook {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }

    #[Get('/library/internal', name: 'library_internal')]
    #[ApiDoc(hidden: true)]
    public function internal(): LibraryBook
    {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }

    /**
     * @return CursorPage<LibraryBook>
     */
    #[GetList('/library/feed', name: 'library_feed', pagination: 'cursor')]
    public function feed(CursorPagination $pagination): CursorPage
    {
        return new CursorPage([], $pagination);
    }

    /**
     * @return list<string>
     */
    #[GetList('/library/genres', name: 'library_genres', pagination: false)]
    public function genres(): array
    {
        return [];
    }
}
