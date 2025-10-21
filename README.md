# Noddy Book Guessing Game

A multi-player turn-based word guessing game built with PHP7 and MySQL5. Players take turns creating imaginary "Noddy" book titles and guessing each other's creations!

## Features

- **Multi-user authentication** with email verification
- **Secure** - CSRF protection, XSS prevention, SQL injection protection, password hashing
- **Turn-based gameplay** - Players take turns being the Active Player
- **Real-time game updates** via auto-refresh
- **Fisher Price style UI** - Bright, colorful, simple interface
- **No external libraries** - Pure PHP7 and MySQL5

## Game Rules

### Players
- 2 or more players
- One **Active Player** holds the secret title
- Others are **Guessers**

### Title Rules
- Must be 2-7 words
- Must contain "Noddy"
- No offensive words

### Gameplay
1. Active Player creates a secret Noddy book title
2. Only the **initials** of each word are shown to other players
3. Guessers can:
   - **ASK** yes/no questions about specific words
   - **GUESS** the complete title
4. When a word is correctly identified, Active Player **reveals** it
5. First correct guess wins - that player becomes the new Active Player!

## Installation

### Requirements
- PHP 7.0 or higher
- MySQL 5.x
- Apache with mod_rewrite (or equivalent web server)
- Mail server for email verification

### Setup Steps

1. **Clone or download** this repository to your web server

2. **Import the database schema**
   ```bash
   mysql -u root -p < database/schema.sql
   ```

3. **Configure database connection**
   - Edit `config/database.php`
   - Update DB_USER and DB_PASS with your MySQL credentials
   ```php
   define('DB_USER', 'your_mysql_username');
   define('DB_PASS', 'your_mysql_password');
   ```

4. **Configure web server**
   - Point your document root to the project directory
   - Ensure `.htaccess` is enabled (for Apache)
   - For nginx, configure similar rewrite rules

5. **Set up email**
   - Ensure your PHP installation can send emails
   - Configure SMTP or sendmail
   - For production, update the `From` header in `signup.php`

6. **Set permissions**
   ```bash
   chmod 755 /path/to/Noddy
   ```

7. **Access the application**
   - Navigate to your server URL in a browser
   - You'll be redirected to the login page
   - Click "Sign up here" to create your first account

## File Structure

```
Noddy/
├── config/
│   └── database.php         # Database connection config
├── css/
│   └── style.css           # Fisher Price style CSS
├── database/
│   └── schema.sql          # MySQL database schema
├── includes/
│   └── security.php        # Security helper functions
├── index.php               # Main entry point
├── login.php               # Login page
├── signup.php              # Registration page
├── verify.php              # Email verification
├── logout.php              # Logout handler
├── lobby.php               # Game lobby
├── game.php                # Main game interface
├── .htaccess              # Apache configuration
└── README.md              # This file
```

## Security Features

- **Password Hashing**: BCrypt with cost factor 12
- **CSRF Protection**: Token-based validation on all forms
- **XSS Prevention**: All output is sanitized
- **SQL Injection Protection**: Prepared statements with PDO
- **Session Security**: Secure session configuration
- **Rate Limiting**: Protection against brute force attacks
- **Email Verification**: Required before login
- **Input Validation**: Server-side validation on all inputs

## Usage

### Creating an Account
1. Go to the signup page
2. Enter username, email, and password
3. Check your email for verification link
4. Click the link to verify your account
5. Login with your credentials

### Starting a Game
1. From the lobby, click "Create Game"
2. Share the game code with friends
3. Wait for players to join
4. Any player can start by setting the first secret title

### Playing as Active Player
1. Set your secret Noddy title (2-7 words, must contain "Noddy")
2. Answer yes/no questions from other players
3. Reveal words when correctly identified by guessers
4. Wait for someone to guess the complete title

### Playing as Guesser
1. View the initials of the secret title
2. Ask yes/no questions about specific words
3. Guess the complete title when you think you know it
4. If correct, you become the new Active Player!

## Customization

### Changing Colors
Edit `css/style.css` to customize the Fisher Price color scheme:
- Primary color: `#FF6B6B` (coral red)
- Success color: `#6BCB77` (green)
- Accent color: `#FFD93D` (yellow)
- Background gradient: `#667eea` to `#764ba2` (purple)

### Adding More Offensive Words
Edit `includes/security.php` and add to the `$offensiveWords` array in the `containsOffensiveWords()` function.

### Adjusting Game Rules
- Word count: Edit `validateNoddyTitle()` in `includes/security.php`
- Scoring system: Modify the score updates in `game.php`
- Time limits: Add timer logic to `game.php`

## Troubleshooting

### Email verification not working
- Check your PHP mail configuration
- Verify SMTP settings
- Check spam folder
- For testing, you can manually update the database:
  ```sql
  UPDATE users SET email_verified = 1 WHERE username = 'yourusername';
  ```

### Database connection errors
- Verify MySQL is running
- Check credentials in `config/database.php`
- Ensure database exists (run schema.sql)

### Session issues
- Check PHP session configuration
- Ensure write permissions on session directory
- Clear browser cookies

### Game not updating
- The game auto-refreshes every 5 seconds
- Ensure JavaScript is enabled
- Check browser console for errors

## Production Deployment

Before deploying to production:

1. **Update database credentials** in `config/database.php`
2. **Enable HTTPS** and update session settings:
   ```php
   ini_set('session.cookie_secure', 1); // In includes/security.php
   ```
3. **Configure proper email** settings in `signup.php`
4. **Set error reporting** appropriately:
   ```php
   error_reporting(0); // Hide errors from users
   ini_set('display_errors', 0);
   ```
5. **Backup database** regularly
6. **Monitor logs** for security issues

## License

This project is provided as-is for educational purposes.

## Support

For issues or questions, please refer to the code comments or create an issue in the repository.

## Credits

Built with vanilla PHP7 and MySQL5 - no external libraries or frameworks!
