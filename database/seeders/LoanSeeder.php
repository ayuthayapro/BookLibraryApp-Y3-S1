<?php

namespace Database\Seeders;

use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Seeder;

class LoanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $librarian = User::firstOrCreate(
            ['email' => 'librarian@example.com'],
            [
                'name' => 'Head Librarian',
                'password' => 'password',
                'status' => 'active',
            ]
        );

        $member = User::firstOrCreate(
            ['email' => 'student@example.com'],
            [
                'name' => 'Alice Student',
                'password' => 'password',
                'status' => 'active',
            ]
        );

        $copies = BookCopy::orderBy('id')->get();
        $members = User::whereIn('email', ['student@example.com', 'laura.schmidt@example.net'])
            ->get();

        if ($members->isEmpty()) {
            $members = collect([$member]);
        }

        if ($copies->count() >= 3) {
            // 1 active loan (recent)
            Loan::firstOrCreate(
                [
                    'user_id' => $member->id,
                    'book_copy_id' => $copies[0]->id,
                ],
                [
                    'issued_by' => $librarian->id,
                    'borrowed_at' => now()->subDays(3)->format('Y-m-d'),
                    'due_at' => now()->addDays(11)->format('Y-m-d'),
                    'returned_at' => null,
                    'status' => 'borrowed',
                ]
            );

            // 1 returned loan
            Loan::firstOrCreate(
                [
                    'user_id' => $member->id,
                    'book_copy_id' => $copies[1]->id,
                ],
                [
                    'issued_by' => $librarian->id,
                    'borrowed_at' => now()->subDays(20)->format('Y-m-d'),
                    'due_at' => now()->subDays(6)->format('Y-m-d'),
                    'returned_at' => now()->subDays(7)->format('Y-m-d'),
                    'status' => 'returned',
                ]
            );

            // 1 overdue loan
            Loan::firstOrCreate(
                [
                    'user_id' => $member->id,
                    'book_copy_id' => $copies[2]->id,
                ],
                [
                    'issued_by' => $librarian->id,
                    'borrowed_at' => now()->subDays(25)->format('Y-m-d'),
                    'due_at' => now()->subDays(11)->format('Y-m-d'),
                    'returned_at' => null,
                    'status' => 'overdue',
                ]
            );
        }

        // Seed realistic 14-day circulation history using available copies
        $availableCopies = BookCopy::available()->orderBy('id')->get()->values();
        if ($availableCopies->isNotEmpty()) {
            $recentHistory = [
                ['borrowAgo' => 13, 'returnAgo' => 9,  'status' => 'returned'],
                ['borrowAgo' => 13, 'returnAgo' => 6,  'status' => 'returned'],
                ['borrowAgo' => 12, 'returnAgo' => 5,  'status' => 'returned'],
                ['borrowAgo' => 11, 'returnAgo' => 4,  'status' => 'returned'],
                ['borrowAgo' => 10, 'returnAgo' => 3,  'status' => 'returned'],
                ['borrowAgo' => 10, 'returnAgo' => 2,  'status' => 'returned'],
                ['borrowAgo' => 9,  'returnAgo' => 1,  'status' => 'returned'],
                ['borrowAgo' => 8,  'returnAgo' => 1,  'status' => 'returned'],
                ['borrowAgo' => 7,  'returnAgo' => 0,  'status' => 'returned'],
                ['borrowAgo' => 6,  'returnAgo' => 0,  'status' => 'returned'],
                ['borrowAgo' => 5,  'returnAgo' => 2,  'status' => 'returned'],
                ['borrowAgo' => 4,  'returnAgo' => 1,  'status' => 'returned'],
                ['borrowAgo' => 2,  'returnAgo' => null, 'status' => 'borrowed'],
                ['borrowAgo' => 1,  'returnAgo' => null, 'status' => 'borrowed'],
                ['borrowAgo' => 0,  'returnAgo' => null, 'status' => 'borrowed'],
            ];

            foreach ($recentHistory as $idx => $entry) {
                $copy = $availableCopies[$idx % $availableCopies->count()];
                $borrower = $members[$idx % $members->count()];
                $borrowedDate = now()->subDays($entry['borrowAgo'])->format('Y-m-d');
                $dueDate = now()->subDays($entry['borrowAgo'])->addDays(14)->format('Y-m-d');
                $returnedDate = $entry['returnAgo'] !== null
                    ? now()->subDays($entry['returnAgo'])->format('Y-m-d')
                    : null;

                // Avoid creating duplicate active loans on the same copy
                if ($returnedDate === null && Loan::where('book_copy_id', $copy->id)->whereNull('returned_at')->exists()) {
                    continue;
                }

                $exists = Loan::where('book_copy_id', $copy->id)
                    ->whereDate('borrowed_at', $borrowedDate)
                    ->exists();

                if (! $exists) {
                    Loan::create([
                        'user_id' => $borrower->id,
                        'book_copy_id' => $copy->id,
                        'issued_by' => $librarian->id,
                        'borrowed_at' => $borrowedDate,
                        'due_at' => $dueDate,
                        'returned_at' => $returnedDate,
                        'status' => $entry['status'],
                    ]);
                }
            }
        }
    }
}
