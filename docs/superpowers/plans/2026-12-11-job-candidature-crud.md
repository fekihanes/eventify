# Job and Candidature Forms Implementation Plan

> **For agentic workers:** Implementation is requested in the current workspace and will be executed inline.

**Goal:** Add a JobType-backed job creation page and a candidature listing with create, edit, delete, and flash feedback.

**Architecture:** Keep job creation in `JobController::ajouter2` using `JobType`. Keep candidature creation in `CandidatController`; add the requested listing and candidature edit/delete actions to `JobController`. The home page's Ajouter link targets candidature creation, while job creation has its own route.

**Tech Stack:** PHP 8.2+, Symfony 7.4 Forms, Doctrine ORM, Twig.

**Spec:** User-provided TP instructions in the conversation.

## Global Constraints

- Preserve existing routes and entity mappings unless the TP requires a focused change.
- The `Job.image` relation is nullable, so image selection must remain optional.
- Use Doctrine persistence and redirect after successful submissions.

## Review Focus

- Job creation with no image selected must remain valid.
- A candidature with a nullable date must render without a Twig error.
- Editing or deleting an unknown candidature ID must return 404.
- Invalid form submissions must not persist partial data.
- The home-page Ajouter link must create a candidature, not a job.

---

### Task 1: Job creation form

**Files:**

- Create: `src/Form/JobType.php`
- Modify: `src/Controller/JobController.php`
- Create: `templates/job/ajouter.html.twig`

**Interfaces:**

- `JobType` binds to `App\Entity\Job`, includes its editable job fields, optional `Image` EntityType, and SubmitType.
- `ajouter2(Request $request, EntityManagerInterface $em): Response` handles, persists, and redirects valid submissions.

- [ ] Check the form class and route exist with `php bin/console debug:router` and PHP lint.
- [ ] Render `/ajouter2` and verify the image selector allows an empty selection.
- [ ] Submit a valid job and verify it appears in `/jobs`.

### Task 2: Candidature list and CRUD

**Files:**

- Modify: `src/Controller/CandidatController.php`
- Modify: `src/Controller/JobController.php`
- Create: `templates/job/home.html.twig`
- Reuse: `templates/candidat/ajouter.html.twig`

**Interfaces:**

- `home(EntityManagerInterface $em): Response` serves `/` with `lesCandidats` and consumes the `notice` flash.
- `edit(Request $request, int $id, EntityManagerInterface $em): Response` edits a candidature and reuses the candidature form view.
- `delete(int $id, EntityManagerInterface $em): Response` removes a candidature and redirects to `home`.
- Candidature creation redirects to `home` after adding the `notice` flash.

- [ ] Verify list, create, edit, and delete routes with `php bin/console debug:router`.
- [ ] Render `/` with empty and populated candidature lists, including a null date.
- [ ] Submit create/edit forms and verify redirects, flash message, and persisted values.
- [ ] Verify unknown IDs return 404; run PHP, Twig, and Doctrine schema validation.
