<?php
/**
 * Controller for managing customer reviews in the admin area.
 *
 * Administrators can view all reviews and delete inappropriate ones.  The
 * list of reviews is sorted by ID for easier navigation.
 */
namespace App\Controllers;

class ReviewsController extends AdBaseController
{
    /**
     * Display and handle actions for reviews.
     */
    public function index(): void
    {
        if (!$this->ensureAdmin()) return;
        $reviewModel = new \App\Models\Review();
        $showModel   = new \App\Models\Show();
        // Handle deletion of a review
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
            $rid = (int)$_POST['delete_id'];
            if ($rid > 0) {
                if ($reviewModel->delete($rid)) {
                    $_SESSION['success'] = 'Đã xóa đánh giá.';
                } else {
                    $_SESSION['error'] = 'Không thể xóa đánh giá.';
                }
            }
            $this->redirect('index.php?pg=admin-reviews');
            return;
        }
        // Fetch all reviews and optionally filter by show and rating based on query params
        $reviews = $reviewModel->getAll();
        // Obtain all shows for filter dropdown
        $shows   = $showModel->all();
        $showFilter   = isset($_GET['show_id']) ? (int)$_GET['show_id'] : 0;
        $ratingFilter = isset($_GET['rating']) ? (int)$_GET['rating'] : 0;
        if ($showFilter > 0) {
            $reviews = array_filter($reviews, function ($r) use ($showFilter) {
                return isset($r['show_id']) && (int)$r['show_id'] === $showFilter;
            });
        }
        if ($ratingFilter > 0) {
            $reviews = array_filter($reviews, function ($r) use ($ratingFilter) {
                return isset($r['rating']) && (int)$r['rating'] <= $ratingFilter;
            });
        }
        // Sort reviews by ID for consistent ordering
        usort($reviews, function ($a, $b) {
            return ($a['review_id'] ?? 0) <=> ($b['review_id'] ?? 0);
        });
        // Render the reviews view and pass filter data
        $this->renderAdmin('ad_reviews', [
            'reviews'      => $reviews,
            'shows'        => $shows,
            'showFilter'   => $showFilter,
            'ratingFilter' => $ratingFilter
        ]);
    }
}