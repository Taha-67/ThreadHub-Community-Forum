-- ThreadHub development data
-- Import once after schema.sql, into empty tables only.
-- Fictional accounts: local demo use only. All share the public password
-- ThreadHubDemo26!; never import these accounts into a public deployment.
-- No external media, real accounts or database reset operations.

USE `threadhub_db`;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
START TRANSACTION;

INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `bio`, `created_at`) VALUES
    (1, 'alex', 'alex@example.test', '$2y$12$aku.gatv188Z6fRTb83gJO2d.K4ODn2NRAIvkPS6BwfeUhUsPi3ue', 'Web development student. Mostly PHP and CSS.', '2026-10-19 12:00:00'),
    (2, 'riley', 'riley@example.test', '$2y$12$uGNQkffLlHDZu3zrex8JbeT5tTf0UtxXbhVGRveEzzox.P5KWOLc6', 'Learning frontend development and interface design.', '2026-10-18 12:00:00'),
    (3, 'sam', 'sam@example.test', '$2y$12$IY6bKvnlkpC1lApicm1as.c5dZPcl8g3Mn046XsuyVSfcNR2xrhvW', 'Interested in databases and open source.', '2026-10-17 12:00:00'),
    (4, 'maya', 'maya@example.test', '$2y$12$jEQsPKHCHZtHP3XgKGIUXuhK3JSTd4X4laEE5/Th3HB35uWenkLy.', 'Design, typography and photography.', '2026-10-16 12:00:00'),
    (5, 'jordan', 'jordan@example.test', '$2y$12$QLKTGfzyPBNzlmBB8WrRROqddjlYuHdpyLYO4oSG2y1q5vPJIZD7a', 'Building small projects with JavaScript.', '2026-10-15 12:00:00'),
    (6, 'nina', 'nina@example.test', '$2y$12$mn.PDGTPD58cK5UDDFOhX.tnNblxVF3BoQhCaSYITwNBQk0ATFnO2', 'Computer science student. Always learning.', '2026-10-14 12:00:00'),
    (7, 'devon', 'devon@example.test', '$2y$12$ZhS9mya7ZjS/w1ocaivc5eZZG9yMoDLRzr/4dlA54TDDeVCpDjLw.', 'Interested in accessibility and practical web development.', '2026-10-13 12:00:00'),
    (8, 'lee', 'lee@example.test', '$2y$12$dR4CkjLbjmaQRSE9ktgeFOLvv4XSJcabqbQswYNm5cxoB5P0CNucG', 'Weekend coder and casual photographer.', '2026-10-12 12:00:00');

INSERT INTO `categories` (`id`, `name`, `slug`) VALUES
    (1, 'General', 'general'),
    (2, 'Technology', 'technology'),
    (3, 'Programming', 'programming'),
    (4, 'Design', 'design'),
    (5, 'Student Life', 'student-life'),
    (6, 'Projects', 'projects');

INSERT INTO `threads` (`id`, `user_id`, `category_id`, `title`, `content`, `views`, `is_solved`, `created_at`) VALUES
    (1, 1, 3, 'How do you keep nested comments readable on mobile?', 'I am working on a small forum. Desktop indentation looks fine, but after three levels the replies become too narrow on a phone. What approach has worked for you?', 184, 1, '2026-11-29 12:00:00'),
    (2, 2, 4, 'Dark interfaces: pure black or charcoal?', 'I like OLED black, but reading long posts on a charcoal background sometimes feels more comfortable. How do you balance the two?', 137, 0, '2026-11-29 07:00:00'),
    (3, 3, 3, 'PDO prepared statements for a search filter', 'I understand binding search values, but what about sorting by a selected column? Should the column name be validated separately?', 96, 1, '2026-11-29 02:00:00'),
    (4, 4, 4, 'Choosing a font for long discussion threads', 'Looking for a readable sans serif with a little personality. The headings can be expressive, but paragraphs need to stay comfortable.', 72, 0, '2026-11-28 21:00:00'),
    (5, 5, 6, 'Share your small weekend projects', 'I finished a simple habit tracker yesterday. It is not perfect, but the main features work. What have you been building?', 213, 0, '2026-11-28 16:00:00'),
    (6, 6, 5, 'How are you organizing your semester project?', 'I am keeping requirements, diagrams and implementation notes together. Curious how everyone else manages their deadlines.', 82, 0, '2026-11-28 11:00:00'),
    (7, 7, 3, 'Keyboard navigation for a dropdown menu', 'Should a menu close on Escape and return focus to the trigger? I am testing a small menu without a UI library.', 68, 1, '2026-11-28 06:00:00'),
    (8, 8, 1, 'What did you learn this week?', 'I finally figured out how CSS grid and flexbox differ in practice. Small wins count too.', 119, 0, '2026-11-28 01:00:00'),
    (9, 1, 2, 'Local development with XAMPP', 'PHP works from the command line, and MariaDB is running. Is there any reason to switch to a different local setup for a small course project?', 104, 0, '2026-11-27 20:00:00'),
    (10, 3, 3, 'When should a database use a composite key?', 'I have a table for user votes. Each user should vote only once per post. Is a combined user and post key the right way to enforce that?', 91, 1, '2026-11-27 15:00:00'),
    (11, 4, 4, 'Small details that make a website feel polished', 'Consistent spacing and good typography seem to make more difference than adding another animation. What details do you notice first?', 158, 0, '2026-11-27 10:00:00'),
    (12, 2, 6, 'Building a personal portfolio from scratch', 'I am starting with a few actual projects instead of a large hero and lots of placeholders. Any advice on presenting the work clearly?', 116, 0, '2026-11-27 05:00:00'),
    (13, 5, 3, 'A better way to manage JavaScript events?', 'I have repeated click listeners on several dynamic elements. Would delegating events to their parent make this easier?', 59, 0, '2026-11-27 00:00:00'),
    (14, 6, 5, 'Tips for explaining a project during a viva', 'I want to be able to explain why I chose the database relationships and not just show the interface. What should I practice?', 133, 0, '2026-11-26 19:00:00'),
    (15, 7, 2, 'Browser tools you use every day', 'The network panel helped me find a failed request today. What other browser tools are worth learning?', 48, 0, '2026-11-26 14:00:00'),
    (16, 8, 4, 'Photography as a source of design inspiration', 'I have been looking at composition and lighting rather than only interface galleries. It has changed the way I think about spacing.', 37, 0, '2026-11-26 09:00:00'),
    (17, 1, 3, 'Keeping configuration files out of Git', 'I have an example configuration file and a separate local file. Is there anything else I should check before pushing a repository?', 65, 1, '2026-11-26 04:00:00'),
    (18, 2, 1, 'Introduce yourself', 'New here? Tell us what you are interested in or what you are working on at the moment.', 240, 0, '2026-11-25 23:00:00'),
    (19, 3, 2, 'MySQL versus MariaDB for learning SQL', 'I am using MariaDB locally. Most examples in my course use MySQL. Are there any differences to watch for when starting out?', 77, 0, '2026-11-25 18:00:00'),
    (20, 4, 4, 'Designing clear empty states', 'An empty saved-posts page should tell the user what to do next without taking over the whole screen. Any good examples?', 44, 0, '2026-11-25 13:00:00'),
    (21, 5, 6, 'First version of a study planner', 'I have the weekly view working. Next I want to make it easier to add tasks without navigating to another page.', 52, 0, '2026-11-25 08:00:00'),
    (22, 6, 5, 'Working with a partner on a Git repository', 'We are trying to keep commits small and avoid editing the same file at the same time. What workflow is easiest for beginners?', 87, 0, '2026-11-25 03:00:00'),
    (23, 7, 3, 'Accessible focus states on dark backgrounds', 'The default focus ring is difficult to see against some dark surfaces. I am looking for a consistent solution across forms and buttons.', 34, 0, '2026-11-24 22:00:00'),
    (24, 8, 1, 'Favorite resources for learning web development', 'I have been using MDN for CSS and JavaScript. Would like to find a few more resources with practical examples.', 105, 0, '2026-11-24 17:00:00');

-- Insert parents before descendants. Reply 10 is a deleted-parent fixture.
INSERT INTO `replies` (`id`, `thread_id`, `user_id`, `parent_id`, `content`, `deleted_at`, `created_at`) VALUES
    (1, 1, 2, NULL, 'I would cap the visual indentation at three levels. Keep the actual parent relationship in the data so deeper replies can still link back to the right comment.', NULL, '2026-11-29 12:05:00'),
    (2, 1, 1, 1, 'That sounds useful. Would you show the parent username on the flattened replies?', NULL, '2026-11-29 12:10:00'),
    (3, 1, 3, 2, 'Yes. Make the reference clickable and scroll to the original comment. A short highlight makes it easier to find.', NULL, '2026-11-29 12:15:00'),
    (4, 1, 4, 3, 'A subtle accent on the connecting line could help too. I would avoid animating the entire comment.', NULL, '2026-11-29 12:20:00'),
    (5, 1, 2, 4, 'Agreed. The text needs to stay still while reading.', NULL, '2026-11-29 12:25:00'),
    (6, 1, 7, 1, 'Make sure the collapse control is large enough to use on a touch screen.', NULL, '2026-11-29 12:30:00'),
    (7, 1, 5, 1, 'You can use CSS borders with a rounded corner for the curved branch.', NULL, '2026-11-29 12:35:00'),
    (8, 1, 6, 1, 'Test a long username at 360px as well. That can break a layout quickly.', NULL, '2026-11-29 12:40:00'),
    (9, 1, 8, 1, 'A show-more button would help when a branch has a lot of replies.', NULL, '2026-11-29 12:45:00'),
    (10, 1, 5, NULL, NULL, '2026-11-29 15:00:00', '2026-11-29 12:50:00'),
    (11, 1, 6, 10, 'Keeping a placeholder makes sense. Otherwise this reply would lose its context.', NULL, '2026-11-29 12:55:00'),
    (12, 1, 1, 11, 'Thanks. I will keep the descendants visible and remove only the deleted content.', NULL, '2026-11-29 13:00:00'),
    (13, 1, 7, NULL, 'I would also check the tablet layout with the navigation open.', NULL, '2026-11-29 13:05:00'),
    (14, 2, 4, NULL, 'Use black for the outer background and a slightly lighter surface for long text. Contrast matters more than the color alone.', NULL, '2026-11-29 08:10:00'),
    (15, 2, 2, 14, 'I will try a subtle surface difference instead of adding borders to everything.', NULL, '2026-11-29 08:15:00'),
    (16, 3, 3, NULL, 'Bind the search values, and choose the sort column from a fixed list of allowed options.', NULL, '2026-11-29 03:20:00'),
    (17, 3, 1, 16, 'Exactly. A parameter placeholder cannot replace an SQL column identifier.', NULL, '2026-11-29 03:25:00'),
    (18, 4, 7, NULL, 'Start with a good system font and test real paragraphs at phone sizes before choosing a display font.', NULL, '2026-11-28 22:30:00'),
    (19, 5, 8, NULL, 'I made a tiny photo gallery with a keyboard-friendly image viewer.', NULL, '2026-11-28 17:35:00'),
    (20, 5, 5, 19, 'Nice. The keyboard support is a good touch.', NULL, '2026-11-28 17:40:00'),
    (21, 6, 1, NULL, 'Keep the SRS in the repository and update the README once the working features are verified.', NULL, '2026-11-28 12:45:00'),
    (22, 7, 2, NULL, 'Yes, Escape should close the menu and focus should return to the button that opened it.', NULL, '2026-11-28 07:50:00'),
    (23, 10, 1, NULL, 'A composite primary key on user_id and thread_id is a good fit for this relationship.', NULL, '2026-11-27 16:55:00'),
    (24, 10, 3, 23, 'Thanks. That also makes switching a vote simpler.', NULL, '2026-11-27 17:00:00'),
    (25, 11, 4, NULL, 'Consistent alignment and feedback when an action completes make a big difference.', NULL, '2026-11-27 12:05:00'),
    (26, 14, 3, NULL, 'Practice explaining primary keys, foreign keys and how the application validates ownership.', NULL, '2026-11-26 21:10:00'),
    (27, 17, 3, NULL, 'Check that local configuration and uploaded files are ignored. An example file should contain placeholders, not real credentials.', NULL, '2026-11-26 06:15:00'),
    (28, 18, 6, NULL, 'Hi! I am learning PHP and working on a semester project.', NULL, '2026-11-26 01:20:00'),
    (29, 18, 8, NULL, 'I mostly enjoy photography, but I am learning frontend development on the side.', NULL, '2026-11-26 01:25:00'),
    (30, 22, 5, NULL, 'Pull the latest changes before starting and agree on which files each person is working on.', NULL, '2026-11-25 05:30:00');

INSERT INTO `thread_votes` (`user_id`, `thread_id`, `value`) VALUES
    (2, 1, 1),
    (3, 1, 1),
    (4, 1, 1),
    (5, 1, 1),
    (6, 1, 1),
    (7, 1, 1),
    (8, 1, -1),
    (1, 2, 1),
    (3, 2, 1),
    (4, 2, 1),
    (6, 2, -1),
    (1, 3, 1),
    (2, 3, 1),
    (5, 3, 1),
    (7, 4, 1),
    (2, 5, 1),
    (4, 5, 1),
    (8, 5, 1),
    (3, 6, 1),
    (1, 7, 1),
    (4, 8, 1),
    (1, 10, 1),
    (7, 10, 1),
    (2, 11, 1),
    (1, 14, 1),
    (5, 18, 1),
    (8, 18, 1),
    (3, 24, 1);

INSERT INTO `reply_votes` (`user_id`, `reply_id`, `value`) VALUES
    (1, 1, 1),
    (3, 1, 1),
    (4, 1, 1),
    (7, 1, 1),
    (2, 3, 1),
    (1, 3, 1),
    (4, 3, 1),
    (2, 4, 1),
    (3, 6, 1),
    (1, 7, 1),
    (1, 11, 1),
    (7, 11, 1),
    (2, 14, 1),
    (4, 16, 1),
    (3, 22, 1),
    (3, 23, 1),
    (1, 27, 1),
    (5, 28, 1),
    (2, 29, 1),
    (8, 30, -1);

INSERT INTO `saved_posts` (`user_id`, `thread_id`, `created_at`) VALUES
    (1, 2, '2026-11-29 16:00:00'),
    (1, 7, '2026-11-29 16:00:00'),
    (2, 1, '2026-11-29 16:00:00'),
    (2, 11, '2026-11-29 16:00:00'),
    (3, 17, '2026-11-29 16:00:00'),
    (4, 1, '2026-11-29 16:00:00'),
    (6, 14, '2026-11-29 16:00:00'),
    (7, 3, '2026-11-29 16:00:00'),
    (8, 5, '2026-11-29 16:00:00');

COMMIT;
