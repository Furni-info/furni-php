// Tests for the online chart's hover layer in public/assets/presence-chart.js:
//     node --test tests/js/presence-chart.test.cjs     (or: composer test)
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { bucketAt } = require('../../public/assets/presence-chart.js');

test('a point snaps to the bucket it falls in', () => {
  // Three buckets between x 52 and 744: each 230.67 wide.
  assert.equal(bucketAt(60, 52, 744, 3), 0);
  assert.equal(bucketAt(400, 52, 744, 3), 1);
  assert.equal(bucketAt(743, 52, 744, 3), 2);
});

test('outside the plot snaps to the nearest end, never past it', () => {
  assert.equal(bucketAt(0, 52, 744, 3), 0);
  assert.equal(bucketAt(760, 52, 744, 3), 2);
});

test('no buckets, no index', () => {
  assert.equal(bucketAt(100, 52, 744, 0), -1);
});
