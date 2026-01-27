# RSS AI Rewriter - System Context for LLMs

## 🧠 System Architecture
This plugin is an automated news aggregator and rewriter for WordPress. It fetches RSS feeds, selects relevant news using AI, rewriting them, and publishing them as new posts.

### 🔑 Key Modules
1.  **Automation Manager** (`includes/services/class-automation-manager.php`):
    -   **Role**: The "Brain" or Orchestrator.
    -   **Responsibility**: manages the daily cron cycle.
    -   **Flow**: Fetch RSS -> Prioritize (AI) -> Filter (Urgent/Important) -> Publish.
    -   **Critical Logic**: Enforces `max_daily_posts` limit strictly.

2.  **AI Rewriter** (`includes/class-ai-rewriter.php`):
    -   **Role**: The "Intellect".
    -   **Responsibility**: Interface with OpenAI/xAI APIs.
    -   **Key Methods**: `prioritize_items` (Ranking), `rewrite_content` (Text Gen), `generate_image` (DALL-E).

3.  **RSS Manager & Fetcher** (`includes/class-rss-manager.php`, `includes/services/class-feed-fetcher.php`):
    -   **Role**: The "Eyes".
    -   **Responsibility**: Fetch raw XML from external feeds.
    -   **Constraint**: Fetches up to 100 items per feed to avoid data gaps.
    -   **Logic**: Filters duplicates using GUIDs stored in WP Options.

4.  **Post Publisher** (`includes/class-post-publisher.php`):
    -   **Role**: The "Hands".
    -   **Responsibility**: Creates WP Post objects, uploads images, sets taxonomies.

6.  **AI & Model Logic** (`includes/services/class-ai-client.php`, `class-ai-image-service.php`):
    -   **Smart Fallback** (v1.5.6+):
        -   **429 (Quota)**: Auto-retries after 3-4s.
        -   **404 (Missing)**: Chains fallbacks (e.g., `flash` -> `pro` -> `flash-001`).
        -   **Imagen**: Bidirectional fallback (002 <-> 001).
    -   **Visual Agent**: Now uses the **Global Content Model** setting for prompt generation prompts (no longer hardcoded).

## 🚨 Critical Constraints & Alerts

### 1. OpenAI Billing Limit
-   **File**: `includes/services/class-ai-image-service.php`
-   **Trigger**: API Error `billing_hard_limit_reached`.
-   **Action**: Automatically **DISABLES** image generation (`rss_ai_rewriter_featured_image = 0`) to prevent infinite loop errors.
-   **Log**: "CRITICAL: OpenAI Billing Hard Limit Reached".

### 2. Daily Post Limit (Capping)
-   **File**: `includes/services/class-automation-manager.php`
-   **Logic**: User sets a max daily limit (e.g., 1 post).
-   **Behavior**: Even if AI marks 10 items as "Urgent", the system sorts them by score and **cuts** the list to respect the limit.
-   **Reasoning**: Cost control and content cadence.

### 3. Strict Partitioning (Prioritization)
-   **File**: `includes/class-ai-rewriter.php` (Method: `filter_items_by_category`)
-   **Rule**:
    -   **URGENT**: Keep ALL (subject to Daily Cap).
    -   **IMPORTANT**: Keep EXACTLY 1 random item (for variety).
    -   **NORMAL**: Discard ALL.

## 🔄 Data Flow
1.  **Cron/Manual Trigger** -> `Automation_Manager::run_daily_cycle()`
2.  `RSS_Manager::get_new_items()` -> Fetches & Dedupes -> stored in `rss_ai_rewriter_pending_items`.
3.  `AI_Rewriter::prioritize_items()` -> Sends batch to LLM (JSON stripped) -> Returns Scores/Categories.
4.  `Automation_Manager` -> Filters List -> **Sorts by Score** -> **Slices to Max Limit**.
5.  `Post_Publisher` -> Generates Content -> Image Agent (User Model) -> Imagen (w/Fallback) -> Inserts Post.
6.  `rss_ai_rewriter_logs` -> Updates success/failure log.

## 🛠️ Debugging
-   **Logs**: Stored in WP Option `rss_ai_rewriter_debug_log`.
-   **View**: Admin Dashboard -> Debug Tab.
-   **Common Issues**:
    -   "404 Not Found": Check if model exists or is whitelisted. (Fallback usually handles this).
    -   "JSON Fatal Error": Logged if LLM returns bad JSON. (v1.5.7 regex fixer mitigates this).
    -   "No news fetching": Check RSS Feed URL validity in Feed Fetcher comments.
