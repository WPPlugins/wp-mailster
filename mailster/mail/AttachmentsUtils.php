<?php
	/**
	 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
	 * @license GNU/GPL, see license.txt
	 * WP Mailster is free software; you can redistribute it and/or
	 * modify it under the terms of the GNU General Public License 2
	 * as published by the Free Software Foundation.
	 * 
	 * WP Mailster is distributed in the hope that it will be useful,
	 * but WITHOUT ANY WARRANTY; without even the implied warranty of
	 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	 * GNU General Public License for more details.
	 * 
	 * You should have received a copy of the GNU General Public License
	 * along with WP Mailster; if not, write to the Free Software
	 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA
	 * or see http://www.gnu.org/licenses/.
	 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

class MstAttachmentsUtils
{

	public static function getDispositionType($dispositionStr){
		$dispositionStr = trim(strtoupper($dispositionStr));
		if($dispositionStr === 'ATTACHMENT'){
			return MstConsts::DISPOSITION_TYPE_ATTACH;
		}elseif($dispositionStr === 'INLINE'){
			return MstConsts::DISPOSITION_TYPE_INLINE;
		}
		return MstConsts::DISPOSITION_TYPE_ATTACH;
	}

    public static function storeAttachments($baseDir, $attachs){
        $log = MstFactory::getLogger();
        $convUtils = MstFactory::getConverterUtils();
        $uploads = wp_upload_dir();
        $saved = array();
        if(empty($attachs)){
            return $saved;
        }
        if(!empty($uploads['error']) || !wp_mkdir_p($uploads['path'])){
            $log->error('Could not create attachment upload directory');
            return $saved;
        }

        // The format marker distinguishes these files from historical archives.
        // Neither a MIME filename nor a MIME type can affect a physical filename.
        $mailDir = false;
        for($attempt = 0; $attempt < 10; $attempt++){
            $folder = 'wpmst-attachments-' . bin2hex(random_bytes(16));
            $candidate = rtrim($uploads['path'], '/\\') . '/' . $folder;
            if(@mkdir($candidate, 0755)){
                $mailDir = $candidate;
                break;
            }
        }
        if($mailDir === false){
            $log->error('Could not create a unique attachment directory');
            return $saved;
        }

        foreach(array_values($attachs) as $index => $attachment){
            $attachmentDir = $mailDir . '/' . $index;
            if(!mkdir($attachmentDir, 0755)){
                $log->error('Could not create attachment directory');
                continue;
            }
            $filename = $convUtils->imapUtf8(rawurldecode($attachment['filename']));
            if($filename === ''){
                $filename = apply_filters('wpmailster_email_processing_attachment_default_filename',
                    MstConsts::ATTACHMENT_NO_FILENAME_FOUND, $attachment);
            }
            $entry = new stdClass();
            // Keep the original name as metadata for downloads and forwarding only.
            $entry->filename = rawurlencode($filename);
            $entry->filepath = rtrim($uploads['subdir'], '/') . '/' . $folder . '/' . $index;
            $entry->content_id = $attachment['content_id'];
            $entry->disposition = self::getDispositionType($attachment['disposition']);
            $entry->type = $attachment['type'];
            $entry->subtype = $attachment['subtype'];
            $entry->params = $attachment['params'];
            $path = $attachmentDir . '/attachment.bin';
            $bytes = file_put_contents($path, $attachment['filedata']);
            if($bytes === false || $bytes !== strlen($attachment['filedata'])){
                @unlink($path);
                @rmdir($attachmentDir);
                $log->error('Could not store attachment completely');
                continue;
            }
            $entry->success = true;
            $saved[] = $entry;
        }
        if(empty($saved)){
            @rmdir($mailDir);
        }
        return $saved;
    }

	public static function getAttachmentTypeString($type, $subtype){
		$log = MstFactory::getLogger();
		$mailUtils 	= MstFactory::getMailUtils();
		$typeStr 	= $mailUtils->getContentTypeString($type);
		$typeStr 	= trim(strtolower($typeStr)) . '/' . trim(strtolower($subtype));
		return $typeStr;
	}

	/**
	 * @param $mailId
	 * @param $attachs
	 */
	public static function saveAttachmentsInDB($mailId, $attachs){
		$log = MstFactory::getLogger();
		global $wpdb;

		for($i=0; $i < count($attachs); $i++){
			$attach = &$attachs[$i];
			$log->debug('Saving to database: ' . print_r($attach, true));
			$query = 'INSERT INTO '
			         . $wpdb->prefix . 'mailster_attachments'
			         . '(id,'
			         . ' mail_id,'
			         . ' filename,'
			         . ' filepath,'
			         . ' content_id,'
			         . ' disposition,'
			         . ' type,'
			         . ' subtype,'
			         . ' params'
			         . ' )VALUES'
			         . ' (NULL,'
			         . '  \'' . $mailId . '\','
			         . '  \'' . $wpdb->_real_escape($attach->filename) . '\','
			         . '  \'' . $wpdb->_real_escape($attach->filepath) . '\','
			         . '  \'' . $wpdb->_real_escape($attach->content_id). '\','
			         . '  \'' . $wpdb->_real_escape($attach->disposition). '\','
			         . '  \'' . $attach->type . '\','
			         . '  \'' . $wpdb->_real_escape($attach->subtype). '\','
			         . '  \'' . $wpdb->_real_escape($attach->params). '\''
			         . ')';
			$result = false;
			$errorMsg = '';
			try {
				$result = $wpdb->query( $query ); // update cache version/state
			} catch (Exception $e) {
				$errorMsg = 'Exception ' . get_class($e) . ' Error No: ' . $e->getCode() . ', Message: ' . $e->getMessage();
                $log->error('Inserting of attachment failed, error: ' . $errorMsg);
                $log->error('Query was: ' . $query);
			}
			$attachId = $wpdb->insert_id;
			if($attachId < 1){
                $log->error('Inserting of attachment failed, error: ' . $errorMsg.' '.$wpdb->last_error);
                $log->error('Query was: ' . $query);
			}else{
				$log->info('Saved attachment ' . $attach->filename . ' of mail ' . $mailId . '  new id: ' . $attachId);
			}
		}
	}

	public static function copyAttachments2Mail($mailIdSource, $mailIdTarget){
		$log = MstFactory::getLogger();
		$log->debug('copyAttachments2Mail: copy attachments of mail '.$mailIdSource . ' to mail '.$mailIdTarget);
		$attachs = self::getAttachmentsOfMail($mailIdSource);
		$log->debug('copyAttachments2Mail: mail '.$mailIdSource . ' has '.count($attachs). ' attachments');
		self::saveAttachmentsInDB($mailIdTarget, $attachs);
	}

	public static function getAttachmentsOfMail($mailId){
		$log = MstFactory::getLogger();
		global $wpdb;
		$query = 'SELECT * from ' . $wpdb->prefix . 'mailster_attachments WHERE mail_id = \''.$mailId.'\' ORDER BY id';
		$attachs = $wpdb->get_results( $query );
		return $attachs;
	}

	public static function getAttachment($attachId){
		$log = MstFactory::getLogger();
		global $wpdb;
		$query = 'SELECT * from ' . $wpdb->prefix . 'mailster_attachments WHERE id = \''.$attachId.'\'';

		$attach = $wpdb->get_row( $query );
		return $attach;
	}

    public static function getAttachmentRelativeFilePath($attachment){
        if(is_object($attachment)){
            $attachment = (array)$attachment;
        }
        if(!is_array($attachment) || empty($attachment['filepath']) || empty($attachment['filename'])){
            return false;
        }
        $folder = str_replace('\\', '/', $attachment['filepath']);
        if(preg_match('~[\x00-\x1f\x7f]|(?:^|/)\.\.?(?:/|$)~', $folder)){
            return false;
        }
        if(preg_match('~(?:^|/)wpmst-attachments-[a-f0-9]{32}/[0-9]+$~D', $folder)){
            $filename = 'attachment.bin';
        }else{
            // Old archives retain their existing layout, with no path traversal.
            $filename = $attachment['filename'];
            if(preg_match('~[\x00-\x1f\x7f/\\\\]~', $filename) || $filename === '.' || $filename === '..'){
                return false;
            }
        }
        return '/' . trim($folder, '/') . '/' . $filename;
    }

    public static function getAttachmentAbsoluteFilePath($attachment){
        $relative = self::getAttachmentRelativeFilePath($attachment);
        if($relative === false){
            return false;
        }
        $uploads = wp_get_upload_dir();
        $base = realpath($uploads['basedir']);
        if($base === false){
            return false;
        }
        $path = $base . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $resolved = realpath($path);
        if($resolved !== false && strpos($resolved, $base . DIRECTORY_SEPARATOR) !== 0){
            return false;
        }
        return $path;
    }

    public static function getAttachmentUrl($attachment){
        $relative = self::getAttachmentRelativeFilePath($attachment);
        if($relative === false){
            return false;
        }
        $uploads = wp_get_upload_dir();
        return rtrim($uploads['baseurl'], '/') . str_replace('%2F', '/', rawurlencode($relative));
    }

	public static function getAttachmentFileContents($attachment){
		$log = MstFactory::getLogger();
		$absolutePath = self::getAttachmentAbsoluteFilePath($attachment);
		if($absolutePath === false){
			return false;
		}

		if(!file_exists($absolutePath) || !is_readable($absolutePath)){
			$log->warning('Attachment file can not be read for archive/details view: ' . $absolutePath);
			return false;
		}

		return file_get_contents($absolutePath);
	}

	public static function deleteAttachmentsOfMail($mailId, $removeEntryFromDB=true){
		$log = MstFactory::getLogger();
		$mailModel = MstFactory::getMailModel();
		$mailModel->setId($mailId);
		$mail = $mailModel->getData();
		if($mail->has_attachments == 1){
			$log->debug('Mail ' . $mailId . ' has attachments, delete them');
            $allAttachmentFolders = array();
			$attachFolder = null;

			$attachs = self::getAttachmentsOfMail($mailId);
            $uploads = wp_get_upload_dir();
            $log->debug('deleteAttachmentsOfMail attachs: '.print_r($attachs, true));
            $log->debug('deleteAttachmentsOfMail upload dir: '.print_r($uploads, true));

			for($i=0; $i < count($attachs); $i++){
				$attach = &$attachs[$i];
                $fname = self::getAttachmentAbsoluteFilePath($attach);
                if($fname === false){
                    $log->warning('Refusing to delete attachment outside the upload directory');
                    continue;
                }
                $attachFolder = dirname($fname);
                $allAttachmentFolders[] = $attachFolder;

				$log->debug('Work with attachment: ' . $fname .' (ID: '.$attach->id.')');
				if(!is_dir($fname)){
					if(file_exists($fname)){
						if(!touch($fname)){
							$log->error('can not touch ' . $fname);
						}
						if(unlink($fname)){
							$log->debug('attachment successfully deleted/unlinked: ' . $fname);
						}else{
							$log->error('attachment not deleted/unlinked: ' . $fname);
						}
					}else{
						$log->error('attachment does not exist: ' . $fname);
					}
				}else{
					$log->error('attachment not a file: ' . $fname);
				}

				if($removeEntryFromDB && $attach->id > 0){
					$log = MstFactory::getLogger();
					global $wpdb;

					$query = 'DELETE FROM ' . $wpdb->prefix . 'mailster_attachments'
					         . ' WHERE id = \''. $attach->id .'\'';
					try {
						$result = $wpdb->query( $query );
					} catch (Exception $e) {
						$errorMsg = 'Exception ' . get_class($e) . ' Error No: ' . $e->getCode() . ', Message: ' . $e->getMessage();
						$log->error('deleteAttachmentsOfMail Failed to delete attachment DB entry of attachment ID: '.$attach->id.', error: ' . $errorMsg);
						return false;
					}
				}
			}

            $parentAttachFolder = null;
            foreach($allAttachmentFolders as $attachFolder){
                // try to delete directory that contained attachments
                if(is_dir($attachFolder)){
                    if(rmdir($attachFolder)){
                        $log->debug('attachment dir successfully deleted: ' . $attachFolder);
                        if(basename($attachFolder) === '0'){ // because this could be something like /2023/03/s6j7t00s/0
                            $log->debug('Go one up...');
                            $parentAttachFolder = dirname($attachFolder); // go one level up
                        }
                    }else{
                        $log->error('attachment dir not deleted: ' . $attachFolder);
                    }
                }else{
                    $log->error('not a directory: ' . $attachFolder);
                }
            }
            if($parentAttachFolder && is_dir($parentAttachFolder)){
                $log->debug('PARENT attachment dir to deal with: ' . $parentAttachFolder);
                if(rmdir($parentAttachFolder)){
                    $log->debug('PARENT attachment dir successfully deleted: ' . $parentAttachFolder);
                }else{
                    $log->error('PARENT attachment dir not deleted: ' . $parentAttachFolder);
                }
            }
		}else{
			$log->debug('Mail ' . $mailId . ' has no attachments to delete');
		}
    }

}
