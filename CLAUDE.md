# Claude instructions

## Keep both server sides in step

This renderer reads props built by a server package that exists twice: the table and form builders: `tranquil-tools/laravel-table-builder` and `tranquil-tools/laravel-form-builder` (PHP), and their Laravel Rust ports `laravel-table-builder-rust` and `laravel-form-builder-rust`.

- A change here that needs new props or new server behaviour needs that change in the PHP package and in its Laravel Rust port, each as its own merge request.
- Release bottom-up: the server packages first, then this renderer.
