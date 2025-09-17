<?php
session_start();
 
// Database connection
$host = 'localhost';
$dbname = 'dbbhccb7u1gaei';
$username = 'uzrprp3rmtdfr';
$password = '#[qI(M3@k1bz';
 
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . htmlspecialchars($e->getMessage()));
}
 
// Handle user registration
if (isset($_POST['register'])) {
    $user = filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING);
    $pass = password_hash($_POST['password'], PASSWORD_DEFAULT);
    try {
        $stmt = $pdo->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        $stmt->execute([$user, $pass]);
        $_SESSION['user'] = $user;
    } catch (PDOException $e) {
        echo "<p class='error'>Registration failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Handle user login
if (isset($_POST['login'])) {
    $user = filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING);
    $pass = $_POST['password'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$user]);
        $userData = $stmt->fetch();
        if ($userData && password_verify($pass, $userData['password'])) {
            $_SESSION['user'] = $user;
        } else {
            echo "<p class='error'>Invalid username or password</p>";
        }
    } catch (PDOException $e) {
        echo "<p class='error'>Login failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Handle tweet posting
if (isset($_POST['tweet']) && isset($_SESSION['user'])) {
    $content = filter_input(INPUT_POST, 'tweet_content', FILTER_SANITIZE_STRING);
    $user = $_SESSION['user'];
    try {
        $stmt = $pdo->prepare("INSERT INTO tweets (user_id, content) VALUES ((SELECT id FROM users WHERE username = ?), ?)");
        $stmt->execute([$user, $content]);
    } catch (PDOException $e) {
        echo "<p class='error'>Error posting tweet: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Handle follow/unfollow
if (isset($_POST['follow']) && isset($_SESSION['user'])) {
    $followee = filter_input(INPUT_POST, 'followee', FILTER_SANITIZE_STRING);
    $follower = $_SESSION['user'];
    try {
        $stmt = $pdo->prepare("INSERT INTO follows (follower_id, followee_id) VALUES ((SELECT id FROM users WHERE username = ?), (SELECT id FROM users WHERE username = ?))");
        $stmt->execute([$follower, $followee]);
    } catch (PDOException $e) {
        echo "<p class='error'>Error following user: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
if (isset($_POST['unfollow']) && isset($_SESSION['user'])) {
    $followee = filter_input(INPUT_POST, 'followee', FILTER_SANITIZE_STRING);
    $follower = $_SESSION['user'];
    try {
        $stmt = $pdo->prepare("DELETE FROM follows WHERE follower_id = (SELECT id FROM users WHERE username = ?) AND followee_id = (SELECT id FROM users WHERE username = ?)");
        $stmt->execute([$follower, $followee]);
    } catch (PDOException $e) {
        echo "<p class='error'>Error unfollowing user: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Handle like
if (isset($_POST['like']) && isset($_SESSION['user'])) {
    try {
        $tweet_id = filter_input(INPUT_POST, 'tweet_id', FILTER_VALIDATE_INT);
        $user = $_SESSION['user'];
 
        if (!$tweet_id) {
            throw new Exception("Invalid tweet ID");
        }
 
        // Check if the tweet exists
        $stmt = $pdo->prepare("SELECT id FROM tweets WHERE id = ?");
        $stmt->execute([$tweet_id]);
        if (!$stmt->fetch()) {
            throw new Exception("Tweet does not exist");
        }
 
        // Check if the user has already liked the tweet
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM likes WHERE user_id = (SELECT id FROM users WHERE username = ?) AND tweet_id = ?");
        $stmt->execute([$user, $tweet_id]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception("You have already liked this tweet");
        }
 
        // Insert the like
        $stmt = $pdo->prepare("INSERT INTO likes (user_id, tweet_id) VALUES ((SELECT id FROM users WHERE username = ?), ?)");
        $stmt->execute([$user, $tweet_id]);
    } catch (Exception $e) {
        echo "<p class='error'>Error liking tweet: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Handle comment
if (isset($_POST['comment']) && isset($_SESSION['user'])) {
    $tweet_id = filter_input(INPUT_POST, 'tweet_id', FILTER_VALIDATE_INT);
    $content = filter_input(INPUT_POST, 'comment_content', FILTER_SANITIZE_STRING);
    $user = $_SESSION['user'];
    try {
        $stmt = $pdo->prepare("INSERT INTO comments (user_id, tweet_id, content) VALUES ((SELECT id FROM users WHERE username = ?), ?, ?)");
        $stmt->execute([$user, $tweet_id, $content]);
    } catch (PDOException $e) {
        echo "<p class='error'>Error posting comment: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Handle tweet deletion
if (isset($_POST['delete_tweet']) && isset($_SESSION['user'])) {
    $tweet_id = filter_input(INPUT_POST, 'tweet_id', FILTER_VALIDATE_INT);
    $user = $_SESSION['user'];
    try {
        $stmt = $pdo->prepare("DELETE FROM tweets WHERE id = ? AND user_id = (SELECT id FROM users WHERE username = ?)");
        $stmt->execute([$tweet_id, $user]);
    } catch (PDOException $e) {
        echo "<p class='error'>Error deleting tweet: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Fetch tweets for feed
$feed_tweets = [];
if (isset($_SESSION['user'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT t.id, t.content, t.created_at, u.username,
                   (SELECT COUNT(*) FROM likes WHERE tweet_id = t.id) as like_count
            FROM tweets t
            JOIN users u ON t.user_id = u.id
            WHERE t.user_id IN (SELECT followee_id FROM follows WHERE follower_id = (SELECT id FROM users WHERE username = ?))
            OR t.user_id = (SELECT id FROM users WHERE username = ?)
            ORDER BY t.created_at DESC
        ");
        $stmt->execute([$_SESSION['user'], $_SESSION['user']]);
        $feed_tweets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        echo "<p class='error'>Error fetching feed: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
 
// Fetch profile data
$profile_user = isset($_GET['profile']) ? filter_input(INPUT_GET, 'profile', FILTER_SANITIZE_STRING) : (isset($_SESSION['user']) ? $_SESSION['user'] : null);
$profile_tweets = [];
$followers_count = 0;
$following_count = 0;
$is_following = false;
 
if ($profile_user) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM tweets WHERE user_id = (SELECT id FROM users WHERE username = ?)");
        $stmt->execute([$profile_user]);
        $profile_tweets = $stmt->fetchAll(PDO::FETCH_ASSOC);
 
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM follows WHERE followee_id = (SELECT id FROM users WHERE username = ?)");
        $stmt->execute([$profile_user]);
        $followers_count = $stmt->fetchColumn();
 
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM follows WHERE follower_id = (SELECT id FROM users WHERE username = ?)");
        $stmt->execute([$profile_user]);
        $following_count = $stmt->fetchColumn();
 
        if (isset($_SESSION['user']) && $profile_user !== $_SESSION['user']) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM follows WHERE follower_id = (SELECT id FROM users WHERE username = ?) AND followee_id = (SELECT id FROM users WHERE username = ?)");
            $stmt->execute([$_SESSION['user'], $profile_user]);
            $is_following = $stmt->fetchColumn() > 0;
        }
    } catch (PDOException $e) {
        echo "<p class='error'>Error fetching profile data: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}
?>
 
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Twitter Clone</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f0f2f5;
            color: #fff;
        }
        .container {
            max-width: 600px;
            margin: 20px auto;
            padding: 20px;
        }
        .tweet-box {
            background: #001F3F; /* Navy blue */
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .tweet-box textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            resize: none;
            background-color: #fff;
            color: #000;
        }
        .tweet-box button {
            background: #1DA1F2; /* Twitter blue for buttons */
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 20px;
            cursor: pointer;
        }
        .tweet-box button:hover {
            background: #0d95e8;
        }
        .tweet {
            background: #001F3F; /* Navy blue */
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .tweet img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            vertical-align: middle;
            margin-right: 10px;
        }
        .tweet-actions button {
            background: none;
            border: none;
            cursor: pointer;
            margin-right: 10px;
            color: #1DA1F2; /* Twitter blue */
        }
        .tweet-actions button:hover {
            color: #0d95e8;
        }
        .profile {
            background: #001F3F; /* Navy blue */
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .profile img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            margin-bottom: 10px;
        }
        .auth-form {
            background: #001F3F; /* Navy blue */
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            max-width: 300px;
            margin: 20px auto;
        }
        .auth-form input {
            width: 100%;
            padding: 10px;
            margin: 5px 0;
            border: 1px solid #ddd;
            border-radius: 5px;
            background-color: #fff;
            color: #000;
        }
        .auth-form button {
            background: #1DA1F2; /* Twitter blue */
            color: white;
            border: none;
            padding: 10px;
            border-radius: 5px;
            cursor: pointer;
            width: 100%;
        }
        .auth-form button:hover {
            background: #0d95e8;
        }
        .error {
            color: red;
            font-size: 14px;
            margin: 10px 0;
        }
        .dashboard {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        @media (max-width: 600px) {
            .container {
                padding: 10px;
            }
            .tweet-box, .tweet, .profile, .auth-form {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="container dashboard">
        <?php if (!isset($_SESSION['user'])): ?>
            <div class="auth-form">
                <h2 style="color: #fff;">Register</h2>
                <form method="POST">
                    <input type="text" name="username" placeholder="Username" required>
                    <input type="password" name="password" placeholder="Password" required>
                    <button type="submit" name="register">Register</button>
                </form>
            </div>
            <div class="auth-form">
                <h2 style="color: #fff;">Login</h2>
                <form method="POST">
                    <input type="text" name="username" placeholder="Username" required>
                    <input type="password" name="password" placeholder="Password" required>
                    <button type="submit" name="login">Login</button>
                </form>
            </div>
        <?php else: ?>
            <?php if (isset($_GET['profile'])): ?>
                <div class="profile">
                    <img src="https://via.placeholder.com/80" alt="Profile Picture">
                    <h2><?php echo htmlspecialchars($profile_user); ?></h2>
                    <p>Followers: <?php echo $followers_count; ?> | Following: <?php echo $following_count; ?></p>
                    <?php if ($profile_user !== $_SESSION['user']): ?>
                        <form method="POST">
                            <input type="hidden" name="followee" value="<?php echo htmlspecialchars($profile_user); ?>">
                            <button type="submit" name="<?php echo $is_following ? 'unfollow' : 'follow'; ?>">
                                <?php echo $is_following ? 'Unfollow' : 'Follow'; ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <h3>Tweets</h3>
                    <?php foreach ($profile_tweets as $tweet): ?>
                        <div class="tweet">
                            <p><strong><?php echo htmlspecialchars($profile_user); ?></strong> - <?php echo $tweet['created_at']; ?></p>
                            <p><?php echo htmlspecialchars($tweet['content']); ?></p>
                            <?php if ($profile_user === $_SESSION['user']): ?>
                                <form method="POST">
                                    <input type="hidden" name="tweet_id" value="<?php echo $tweet['id']; ?>">
                                    <button type="submit" name="delete_tweet">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p><a href="index.php" style="color: #1DA1F2;">Back to Feed</a></p>
            <?php else: ?>
                <div class="tweet-box">
                    <form method="POST">
                        <textarea name="tweet_content" rows="3" placeholder="What's happening?" maxlength="280" required></textarea>
                        <button type="submit" name="tweet">Tweet</button>
                    </form>
                </div>
                <h2 style="color: #001F3F;">Your Feed</h2>
                <?php foreach ($feed_tweets as $tweet): ?>
                    <div class="tweet">
                        <img src="https://via.placeholder.com/40" alt="Profile Picture">
                        <p><strong><a href="?profile=<?php echo urlencode($tweet['username']); ?>" style="color: #1DA1F2;"><?php echo htmlspecialchars($tweet['username']); ?></a></strong> - <?php echo $tweet['created_at']; ?></p>
                        <p><?php echo htmlspecialchars($tweet['content']); ?></p>
                        <p>Likes: <?php echo $tweet['like_count']; ?></p>
                        <div class="tweet-actions">
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="tweet_id" value="<?php echo $tweet['id']; ?>">
                                <button type="submit" name="like">Like</button>
                            </form>
                            <button onclick="toggleComment(<?php echo $tweet['id']; ?>)">Comment</button>
                            <div id="comment-<?php echo $tweet['id']; ?>" style="display:none;">
                                <form method="POST">
                                    <input type="hidden" name="tweet_id" value="<?php echo $tweet['id']; ?>">
                                    <textarea name="comment_content" rows="2" placeholder="Add a comment" required></textarea>
                                    <button type="submit" name="comment">Post Comment</button>
                                </form>
                            </div>
                            <?php
                            try {
                                $stmt = $pdo->prepare("SELECT u.username, c.content FROM comments c JOIN users u ON c.user_id = u.id WHERE c.tweet_id = ?");
                                $stmt->execute([$tweet['id']]);
                                $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($comments as $comment):
                            ?>
                                <p><strong><?php echo htmlspecialchars($comment['username']); ?>:</strong> <?php echo htmlspecialchars($comment['content']); ?></p>
                            <?php 
                                endforeach;
                            } catch (PDOException $e) {
                                echo "<p class='error'>Error fetching comments: " . htmlspecialchars($e->getMessage()) . "</p>";
                            }
                            ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p><a href="?profile=<?php echo urlencode($_SESSION['user']); ?>" style="color: #1DA1F2;">View Profile</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
 
    <script>
        function toggleComment(tweetId) {
            const commentSection = document.getElementById('comment-' + tweetId);
            commentSection.style.display = commentSection.style.display === 'none' ? 'block' : 'none';
        }
    </script>
</body>
</html>
