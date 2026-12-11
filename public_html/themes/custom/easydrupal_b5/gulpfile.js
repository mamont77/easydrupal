'use strict';

const gulp = require('gulp'),
  sass = require('gulp-sass')(require('sass')),
  postcss = require('gulp-postcss'),
  autoprefixer = require('autoprefixer');

const publicPath = './dist',
  resourcesPath = './assets';

// Compiles SCSS to dist/css, with source maps in dist/sourcemaps (gulp's
// built-in source map support).
function compileSass() {
  return gulp
    .src([resourcesPath + '/scss/*.scss'], { sourcemaps: true })
    .pipe(
      sass({
        outputStyle: 'expanded',
        precision: 10,
      }).on('error', sass.logError),
    )
    .pipe(
      postcss([
        autoprefixer({
          overrideBrowserslist: ['last 2 versions'],
          grid: true,
          remove: false,
        }),
      ]),
    )
    .pipe(gulp.dest(publicPath + '/css', { sourcemaps: '../sourcemaps' }));
}

function watch() {
  gulp.watch([resourcesPath + '/scss/*.scss'], compileSass);
}

// Define tasks
gulp.task('sass', compileSass);
gulp.task('deploy', compileSass);
gulp.task('watch', watch);

exports.default = watch;
