import {createRequire} from "module";
import {extend} from "./scripts/tasks/util.js";

const require = createRequire(import.meta.url);
export const pjson = require('./package.json');

// Platzhalter werden nur in PHP, XML und INI ersetzt.
// Die Tour-JSONs (tours/*.json) kommen unverändert ins Paket.
const REPLACE_EXT = '{php,xml,ini}';

export const config = {
  paths: {
    copy: [
      {
        casesensitive: false,
        src: 'src/structure/',
        glob: 'src/structure/**/**',
        replaceGlob: `src/structure/**/*.${REPLACE_EXT}`,
        dest: './dist5/',
      },
      {
        casesensitive: false,
        src: 'src/structure/',
        glob: 'src/structure/**/**',
        replaceGlob: `src/structure/**/*.${REPLACE_EXT}`,
        dest: './dist6/',
      }
    ],
    release: [
      {
        src: 'src/structure/',
        glob: 'src/structure/**/**',
        replaceGlob: `src/structure/**/*.${REPLACE_EXT}`,
        dest: 'releasefiles/',
      }
    ],
    package: [
      {
        src: 'releasefiles/plugins/system/kicktours/',
        glob: 'releasefiles/plugins/system/kicktours/**/**',
        dest: 'sourcefiles/plg_system_kicktours/'
      }
    ],
    cleaner: [
      'releasefiles/',
      'sourcefiles/',
      'archives/',
      'package/'
    ],
    updateXML: {
      src: 'update.xml',
      rename: 'oldupdate.xml',
      template: 'updatetemplate.xml',
      changelog: 'changelog.xml',
      dest: './'
    },
  },
  archiver: [
    {
      destination : 'archives/',
      name: 'plg_system_kicktours',
      suffixversion: true,
      types: [
        {
          extension: '.zip',
          type: 'zip',
          options: {
            zlib: { 'level': 9 }
          }
        }
      ],
      folders: [
        'sourcefiles/plg_system_kicktours'
      ],
      files: [
      ]
    }
  ]
};

export const stringsreplace = extend({}, {"[VERSION]": pjson.version}, pjson.placeholder);
